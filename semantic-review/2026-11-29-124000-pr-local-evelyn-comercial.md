# Commercial pipeline upgrades: lead ownership, niche prospecting, e-mail history/bounces, WhatsApp pacing, daily activities

Range `ccbcd21~1..047fe11` on `main` (8 commits) plus the two root SQL scripts. The change set answers Evelyn's requests across the commercial stack. Captured leads now belong to the campaign owner instead of the first super_admin. Apollo niches become industry filters. Lead e-mails, replies and bounces are recorded and shown in a new "E-mails" tab on the CRM card. E-mail templates get a rich editor, a preview and a branded layout. Sequences gain duplication, WhatsApp pacing, a wait for the Apollo phone reveal, conversation re-binding to the sending WhatsApp account, and automatic "Responder o cliente" activities on a new "Atividades do dia" screen. Most decision logic was extracted into pure `*Rules` classes with good unit coverage. The new endpoints sit behind the global CSRF check in `Controller::requireLogin`.

Watch for: a stored XSS path through e-mail templates (regex sanitizer plus `innerHTML` on template bodies, **likely**). The temperature-fix SQL script destroys real engagement scores if it runs twice (**confirmed**). A hard bounce is ignored when a soft "delayed" notice for the same e-mail arrived first (**confirmed**). Sequence duplication keeps the original sender account, so a copy of an LRV-configured sequence sends as LRV (**confirmed**, matches complaint a). The WhatsApp "shadow conversation" merge can swallow a real support conversation (**likely**).

**Verdict**: NEEDS_CHANGES

## High-level view

Lead ownership moved from "first super_admin" to "campaign responsible → campaign creator → super_admin" (`LeadOriginRules::campaignLeadOwner`), and `_reatribuir_leads_captacao_automatica.sql` backfills the old leads. This is the main fix for complaint (c), because the WhatsApp chat list is filtered by `whatsapp_contacts.assigned_to = current user`. The backfill only covers leads logged as `(novo → Super Admin)`. It leaves out pre-existing leads and the separate conversation rows that the incoming webhook creates on the sequence's WhatsApp account, so some captação conversations stay invisible to the owner.

Before each sequence WhatsApp send, the engine moves the lead's conversation to the sending account (`bindContactToInstance`). It merges an "echo" conversation into the lead when that conversation has no CRM data. The echo test looks only at CRM tables. A real support conversation from the same number, assigned to an attendant, passes the test and gets merged and archived.

E-mail output now goes through one path: `EmailProspection::buildHtml` prepares the body, adds the signature and wraps it in a layout. The layout has "ON Solutions Brasil" hard-coded and is applied to every SMTP send, including LRV-domain accounts and inbox replies. The "LRV instead of ON" complaint is driven by which account sends. The change set makes that worse in two places: duplicated sequences inherit the original sender account, and the template preview uses the viewer's own first account instead of the one that will actually send.

Bounce handling is new and mostly careful (hard vs. soft, no removal for 5.7.x policy blocks, propagation to duplicate leads). Deduplication is keyed on the outbound message alone, so a soft notice blocks the later hard one for the same e-mail. Leads with dead addresses stay in sequences and keep receiving e-mail, which hurts the sending domain's reputation.

Templates are sanitized server-side with regexes that miss attributes separated by `/`. The client then parses template HTML with `innerHTML` on live-document elements in four places, one of which runs for every template when the list renders.

The temperature script recomputes from the timeline without marking what it already fixed, so a second run subtracts the Apollo points again. No MariaDB-specific breakage or re-run problem was found in migrations 174–176.

`crm/cardEmails` and `prospection/templatePreview` do no ownership check, while `leadDetail` keeps comercial users on their own leads. Because the cron now also stores e-mails that known leads send outside sequences, any CRM role can read any lead's full e-mail thread by card id.

<details>
<summary>Issues (14)</summary>

1. **[High] Stored XSS via e-mail templates**: `EmailHtmlRules::sanitize` can be bypassed with `<img src="x"/onerror=...>`, and template HTML is parsed with `innerHTML` (`templates.php:113,200`, `_wa_editor.php:122`, `_rich_editor.php:76`). Parse with an inert document (`DOMParser`/`<template>`) on the client and replace the regex sanitizer with a DOM allowlist (HTMLPurifier or `DOMDocument`) on the server. Add bypass tests.
2. **[High] Temperature fix script is destructive on re-run**: `_corrigir_temperatura_leads_captacao.sql` subtracts the Apollo points again on every run. Mark processed contacts (a timeline marker or a fix table) and exclude them, or recompute the score from the non-Apollo timeline deltas.
3. **[High] Hard bounce ignored after soft bounce**: `EmailMessageService.php:583` dedupes per outbound message, so a "delayed" notice blocks the final "failed" one. Dedupe per notice (DSN uid/Message-ID), or let a hard result escalate over an earlier soft one.
4. **[Medium] Echo-merge can absorb a real conversation**: `SequenceEngine::isShadowContact` (`:3197`) ignores `assigned_to`, `service_status` and inbound history. Only merge when the other row is unassigned and holds just the echo or recent messages. Otherwise return CONFLICT. Add a test.
5. **[Medium] Captação conversations still invisible to the owner**: the reatribuir script skips `(existente)` leads and the webhook-created rows on the sequence account (`assigned_to` NULL or SA), and the chat list filters on `assigned_to`. Extend the script to sibling rows with the same phone/JID, and log or surface CONFLICT cases.
6. **[Medium] Duplicated sequence keeps the sender account (LRV complaint)**: `SequenceCopyRules::copyRow` copies `email_account_id`, `whatsapp_instance_id` and `is_active`. On duplicate, reset the account to one of the duplicating user's linked accounts (or NULL with a required choice), save the copy inactive, and highlight the sender on `?copiada=1`.
7. **[Medium] Preview shows a different sender than the real send**: `templatePreview` falls back to the viewer's first account (`ProspectionController.php:122-127`). Pass the sequence's `email_account_id` from the sequence editor and show From name/address in the preview.
8. **[Medium] ON-branded layout forced on every account**: `wrapLayout` (`EmailHtmlRules.php:127-160`) hard-codes the ON footer/alt and logo for LRV-domain accounts and inbox replies. Derive brand/logo/footer from `email_signatures` by sender domain, and skip the layout for thread replies.
9. **[Medium] Any CRM role can read any lead's e-mail thread**: `CrmController::cardEmails` (`:1501`) and `templatePreview` (`ProspectionController.php:115`, any `contact_id`) have no ownership check. Apply the `leadDetail` rule (comercial: lead or card owned by her) after confirming the policy for attendants.
10. **[Medium] Sheet import enrolls other sellers' leads**: `importLeadsSheet` (`CrmController.php:3226-3260`) keeps the existing owner but still enrolls the lead in the importer's sequence. Skip enrollment and report "lead já pertence a X" when the owner differs and the importer isn't super_admin.
11. **[Medium] Apollo may ignore `organization_industries`**: the niche filter is only tested against a fake client (`ApolloApi.php:235-246`). Confirm with `apolloSearchTrace` against the real API (compare `total_entries` with and without the parameter). If it is ignored, map niches to `organization_industry_tag_ids`.
12. **[Medium] N+1 on every Inbox load**: `scheduledEmailsToday` (`SequenceEngine.php:2953-3010`) runs `evalCondition` (1–2 queries) per due participant. Load it lazily via AJAX with a short cache, or batch the condition lookups.
13. **[Low] Bounce fallback matches any quoted address**: `EmailMessageService.php:565` uses every address in the DSN body when no recipient/token is found. Exclude our own `email_accounts` addresses and require the outbound `sent_at` to be earlier than the DSN date.
14. **[Low] Unbounded report query**: `EmailReport::sentEmails` (`:52`) pulls every sent row for up to 366 days with a per-row EXISTS. Aggregate in SQL, or cap custom periods, and make sure `email_events(message_id, event_type)` is indexed.

</details>

<details>
<summary>Details</summary>

### Template XSS: regex sanitizer + live `innerHTML`

`EmailHtmlRules::sanitize` (`app/core/EmailHtmlRules.php:43-50`) strips event handlers with `#\s+on[a-z]+\s*=...#i`, which requires whitespace before `on`. The HTML tokenizer also accepts `/` as an attribute separator, so this payload survives `MessageTemplate::normalizeInput` and is stored:

```html
<img src="x"/onerror="fetch('/users/...')">
```

On the client, template bodies are parsed with `innerHTML` on elements created by the live document. Images in those elements load, and their `onerror` handlers run, even while the element is detached:

```
templates.php:113  plain(html)        → runs for every e-mail template when the list renders
templates.php:200  htmlToText(html)   → switching channel in the editor
_wa_editor.php:122 WaFormat.fromHtml  → e-mail → WhatsApp conversion
_rich_editor.php:76 quill.clipboard.dangerouslyPasteHTML(html) → opening a template in the editor
```

Any role in `ProspectionController::$accessRoles` can save templates, and the list is shared. A comercial user can therefore run script in a super_admin's session, with CSRF tokens available from the meta tag. Confidence: **likely**. The regex gap is confirmed by reading the code. The execution path relies on standard browser behavior for `innerHTML` on document-owned elements. The two preview iframes are sandboxed without `allow-scripts` and are not part of this path. `EmailHtmlRulesTest::testRemoveScriptEventosEJavascript` only covers the whitespace-separated form.

### `_corrigir_temperatura_leads_captacao.sql` is not re-runnable

The script builds `tmp_fix_temp` from every `lead_timeline` score event mentioning `apollo_prospecting`. It sets `lead_score.score = GREATEST(0, score - apollo_points)` and rewrites the briefing temperature where it still equals the value implied by the current score. Nothing records that a contact was already fixed. After a first run, a lead at 60 Apollo points + 6 real points sits at 6 ("quente"). A second run (re-executing in phpMyAdmin, or running it after a partial failure) computes `GREATEST(0, 6 - 60) = 0`. The briefing check matches the corrected value, so the lead becomes "frio" and its real engagement is wiped. Confidence: **confirmed**. The SQL itself is MariaDB-compatible. Because of the temporary table, the whole file must also run in one execution: running "block 1 only" in a separate request fails.

### Bounce deduplication blocks the definitive bounce

`processBounce` looks up the outbound e-mail, then returns `already` when any `email_events` row with `event_type='bounce'` exists for it (`app/core/EmailMessageService.php:583`). Gmail and Exchange commonly send a "Delivery delayed" DSN (classified soft, recorded as a bounce event) followed hours later by the definitive "failed" DSN for the same Message-ID. The second notice is treated as already handled. The lead keeps `email_bounced = 0`, stays in its sequences, and keeps receiving follow-ups at a dead address. Both the cron (`CronController` detectReplies) and the "Verificar e-mails devolvidos" button go through this path. Confidence: **confirmed**. `EmailBounceProcessTest` covers hard-only, soft-only and unknown cases, not soft followed by hard.

A lesser gap sits nearby (`:565`). When a DSN has no `X-Failed-Recipients`, no `Final-Recipient` and no token, every address quoted in the body becomes a candidate, including the sender's own mailbox or a CC. The first one with an outbound row is treated as the bounced lead. The token extraction from the quoted original makes this rare.

### WhatsApp conversation binding, merge, and why captação chats stay hidden

The chat list (`WhatsappController` contacts listing, around line 175) shows each user only the contacts where `assigned_to` is that user. Instance is not a factor. Owner assignment therefore decides whether Evelyn sees a captação conversation.

```
Apollo campaign ──► LeadResolver (new lead: assigned_to = campaign owner)    [fixed in 13f2795]
        │
Sequence WhatsApp ──► bindContactToInstance(lead, seqInstance, realJid) ──► sendText
        │                     │
        │                     ├─ BIND: move lead row to seqInstance
        │                     ├─ MERGE: other row (seqInstance, jid) "is shadow" → messages moved, row archived
        │                     └─ CONFLICT: other row has CRM data → lead not moved; replies land on the other row
        ▼
Lead replies ──► webhook ──► row (seqInstance, jid) ──► visible only to its assigned_to
```

`isShadowContact` (`app/core/SequenceEngine.php:3197`) treats a row as an echo when it has no `lead_email` and no rows in CRM tables. It ignores `assigned_to`, `service_status`, `is_archived` and how many inbound messages it holds. Take an existing client who already talks to an attendant on the company number the sequence uses. That conversation is merged: all its messages move under the lead (owned by the seller), and the attendant's row is archived with `phone = NULL` and a `merged_…` JID. Nothing is deleted, but the attendant loses the conversation from their list. Confidence: **likely**. `SequenceWhatsappChannelTest::testOutraConversaComDadosDoCrmNaoEMexida` covers the CRM-data case only. The bind also happens before `sendText`, so a failed send still moves the conversation.

For complaint (c), `_reatribuir_leads_captacao_automatica.sql` only touches `whatsapp_contacts` rows that a campaign log marks `(novo%Super Admin)` and that are still owned by `@sa`. Three cases stay hidden from the owner. Leads logged `(existente)` keep their prior owner by design. Rows the webhook created on the sequence's account before this change are separate contacts with `assigned_to` NULL or SA, and so are rows left in CONFLICT. Reply activities follow `contact.assigned_to` (`SalesActivityRules::replyOwner`), so for not-yet-reassigned leads they also go to the super_admin. Confidence: **likely**.

### Sender identity: LRV vs ON

The From address is the sequence's `email_account_id`, or silently the first active account (`resolveAccount`, `SequenceEngine.php:3080`; pre-existing). The signature follows the sender's domain (`signatureForSender`, with seeded `lrvweb.com.br`). This change set adds three behaviors that feed the complaint:

- `EmailSequence::duplicate` → `SequenceCopyRules::copyRow` copies every column except id/timestamps. That includes `email_account_id`, `whatsapp_instance_id` and `is_active`, while `created_by` becomes the duplicating user. If Evelyn duplicates a sequence set to an LRV account, her copy sends as LRV with the LRV signature. Confidence: **confirmed**.
- `templatePreview` (`ProspectionController.php:122-127`) uses the `account_id` from the request, or else the viewer's first linked account. The sequence editor's preview has no account to pass, so the preview can show the ON signature while the real send goes out through the sequence's account or the first active one. Confidence: **likely**.
- `EmailProspection::sendEmail` now always calls `buildHtml`, which wraps the body in `wrapLayout` with the `app_logo` and the hard-coded "ON Solutions Brasil" alt/footer (`EmailHtmlRules.php:127-160`). LRV-domain e-mails go out with ON chrome around an LRV signature, and inbox replies (`ProspectionController.php:665`) get the full marketing card. Confidence: **confirmed**.

For complaint (b), these commits contain no code path that sends the same e-mail twice. Signature and layout are idempotent through their markers, and the cron dedupes by IMAP uid. A duplicated active sequence enrolled with the same leads as the original would produce parallel e-mails; whether `enroll` prevents a lead from being active in two sequences was not verified here.

### Lead data exposure through the new read endpoints

`crm/cardEmails/{cardId}` returns full outbound bodies and the lead's reply text for any card. `cardDetail` now also returns the profile and e-mail summary for any card. Both are open to `super_admin, attendant, whatsapp_agent, comercial` with no ownership check (`CrmController.php:1449,1501`). The cron change makes this broader: e-mails from any address matching a lead's `lead_email` are now stored even outside sequences (`recordLeadEmail`), so customers' unrelated messages to the mailbox show up in the card. Boards are shared in this app, but `leadDetail`/`toggleArchiveLead` restrict comercial users to their own leads, and this is the stricter of the two existing rules. `templatePreview` loads `SELECT * FROM whatsapp_contacts WHERE id = ?` for any posted `contact_id` and returns the rendered name/company/e-mail. Confidence: **confirmed** that no check exists. Whether it breaks policy is a business decision.

`importLeadsSheet` keeps the existing owner of a deduplicated lead (correct) but still enrolls it into the importer's sequence (`CrmController.php:3257`). The other seller's lead then gets e-mails from Evelyn's sequence and account. Confidence: **confirmed**. `enrollLead` has the same gap, so this extends an existing pattern to bulk imports.

### Apollo niche filter parameter

Niches map to English industry names sent as `organization_industries[]` (`ApolloApi.php:235-246`, `ApolloNicheRules`). Apollo's documented People API Search exposes industry filtering through `organization_industry_tag_ids` (tag ids), not free-text industry names. If Apollo ignores the unknown key, niche campaigns run with only titles, locations and size filters. They then capture and reveal off-niche people and still look healthy. All tests (`ApolloApiPayloadTest`, `ApolloNicheCampaignTest`) use a fake client and only assert the payload. Confidence: **likely**. Check it with one real `apolloSearchTrace` with and without the parameter.

### Inbox "programados hoje" cost

`ProspectionController::inbox` calls `scheduledEmailsToday` on every Inbox page view. The method loads every active participant due by 23:59 across the account's sequences, then walks each graph. At condition nodes it calls `evalCondition`, which issues 1–2 queries per participant (`SequenceEngine.php:2466-2495`). It also runs `sentToday` per sequence. A few thousand enrolled leads means thousands of queries per page view on the shared MariaDB. Confidence: **likely**. `EmailReport::sentEmails` has the same shape on the dashboard: it pulls every sent row for up to 366 days, with a correlated EXISTS per row.

### Test coverage

The pure rules have good unit coverage, and integration tests create and clean up their own data in `helpdesk_on_test`. Not tested: soft→hard bounce on one message; sanitizer bypass forms (`/` separator, `<svg onload>`); authorization on `cardEmails`, `templatePreview`, `activities/*`, `importLeadsSheet` with another seller's lead; merge against an assigned or support conversation; the Apollo industry parameter against the real API; both root SQL scripts (including a second run); the LRV/ON sender shown in preview vs. actually used. Neither suite was run as part of this review. Real Apollo, SMTP/IMAP DSNs and Evolution API sends can only be checked manually in an environment with those integrations.

</details>

<details>
<summary>File map</summary>

- `_corrigir_temperatura_leads_captacao.sql`: subtracts Apollo profile points from engagement score/temperature (one-off, not idempotent).
- `_reatribuir_leads_captacao_automatica.sql`: reassigns SA-owned captação leads/cards to the campaign owner.
- `app/controllers/ActivitiesController.php`: new "Atividades do dia" screen and endpoints.
- `app/controllers/CrmController.php`: card profile/origin, `cardEmails`, sheet import, niche filters, cursor reset on filter change, bounce clear on e-mail change.
- `app/controllers/CronController.php`: bounce handling, reply text capture, storing out-of-sequence lead e-mails.
- `app/controllers/ProspectionController.php`: template screen/CRUD/preview, server-side variable rendering, inbox schedule count.
- `app/controllers/SequencesController.php`: duplicate, bounce scan, pacing and reply-activity settings.
- `app/core/Apollo*`: niche→industry rules, ICP/score rules, cursor with search variants, owner = campaign owner.
- `app/core/EmailBounce*`, `EmailMessageService.php`, `ImapReader.php`: DSN parsing, bounce processing, reply text, FT_PEEK.
- `app/core/EmailHtmlRules.php`, `app/models/EmailProspection.php`: sanitize, inline Quill styles, layout on every send.
- `app/core/EmailReportRules.php`, `app/models/EmailReport.php`, `app/views/crm/_email_report.php`: period e-mail report.
- `app/core/EmailThreadRules.php`, `app/models/LeadEmailHistory.php`: card e-mail history.
- `app/core/SequenceEngine.php` (+ `SequencePhoneWaitRules`, `WhatsappPacingRules`, `WhatsappContactBindingRules`): reply activities, phone wait, pacing, instance binding/merge, scheduled count, HTML bodies.
- `app/core/Lead*Rules.php`, `LeadResolver.php`, `LeadScoreService.php`, `SchemaInfo.php`, `SalesActivityRules.php`, `SequenceCopyRules.php`: supporting rules.
- `app/models/*`: CrmBoard profile columns, SalesActivity, MessageTemplate normalize/renderHtml, EmailSequence duplicate.
- `app/views/*`: activities screen, board profile + e-mails tab, import modal, templates screen, rich/WhatsApp editors, sequence editor, inbox banner, sidebar badge.
- `migrations/174–176`: profile/origin columns + backfill, WhatsApp gap columns, `sales_activities` + toggle.
- `tests/`, `tests-e2e/`: unit, integration and Playwright coverage for the above.

Full diff: `git diff ccbcd21~1..047fe11`.

</details>
