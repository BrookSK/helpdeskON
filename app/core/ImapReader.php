<?php

/**
 * Leitor de e-mails via IMAP usando a extensão php-imap.
 * Conecta a uma conta e busca/le mensagens da caixa de entrada.
 */
class ImapReader
{
    private $connection = null;
    /** Todos os UIDs da caixa nesta conexão (a leitura em lotes não refaz a busca). */
    private $allUids = null;
    private $lastScannedUid = 0;
    private $host;
    private $port;
    private $encryption;
    private $username;
    private $password;

    public function __construct($account)
    {
        $this->host = $account['imap_host'];
        $this->port = (int)($account['imap_port'] ?? 993);
        $this->encryption = $account['imap_encryption'] ?? 'ssl';
        $this->username = $account['smtp_username'];
        $this->password = EmailAccount::decryptPassword($account['smtp_password']);
    }

    /**
     * Conecta ao servidor IMAP.
     * @return bool|string true em sucesso, string de erro em falha
     */
    public function connect()
    {
        if (!function_exists('imap_open')) {
            return 'Extensão PHP IMAP não está instalada no servidor.';
        }

        $mailbox = $this->buildMailboxString();

        // Suprimir warnings do imap_open
        imap_timeout(IMAP_OPENTIMEOUT, 10);
        $this->connection = @imap_open($mailbox, $this->username, $this->password, 0, 1);

        if (!$this->connection) {
            $error = imap_last_error();
            return 'Falha ao conectar IMAP: ' . ($error ?: 'Erro desconhecido');
        }

        return true;
    }

    /**
     * Busca e-mails da caixa de entrada (INBOX).
     * @param int $limit Quantidade máxima de e-mails
     * @param int $offset Offset (para paginação simples)
     * @param string|null $search Critério de busca IMAP (ex: 'FROM "fulano"')
     * @return array Lista de e-mails com metadados
     */
    public function fetchMessages($limit = 30, $offset = 0, $search = null)
    {
        if (!$this->connection) return [];

        // Buscar UIDs
        if ($search) {
            $uids = imap_search($this->connection, $search, SE_UID);
        } else {
            $uids = imap_search($this->connection, 'ALL', SE_UID);
        }

        if (!$uids) return [];

        // Ordenar do mais recente para o mais antigo
        rsort($uids);

        // Aplicar paginação
        $uids = array_slice($uids, $offset, $limit);

        $messages = [];
        foreach ($uids as $uid) {
            $header = @imap_fetchheader($this->connection, $uid, FT_UID);
            $headerInfo = @imap_headerinfo($this->connection, imap_msgno($this->connection, $uid));
            $overview = @imap_fetch_overview($this->connection, (string)$uid, FT_UID);

            if (!$headerInfo || empty($overview)) continue;

            $ov = $overview[0];
            $messages[] = [
                'uid' => $uid,
                'msgno' => $ov->msgno ?? null,
                'subject' => isset($ov->subject) ? $this->decodeMime($ov->subject) : '(Sem assunto)',
                'from' => isset($headerInfo->from[0]) ? $this->formatAddress($headerInfo->from[0]) : '—',
                'from_email' => isset($headerInfo->from[0]) ? ($headerInfo->from[0]->mailbox . '@' . $headerInfo->from[0]->host) : '',
                'to' => isset($headerInfo->to[0]) ? $this->formatAddress($headerInfo->to[0]) : '—',
                'date' => ImapDateRules::toSql($ov->date ?? null, isset($ov->udate) ? (int) $ov->udate : null),
                'seen' => isset($ov->seen) && $ov->seen,
                'flagged' => isset($ov->flagged) && $ov->flagged,
                'size' => $ov->size ?? 0,
                'has_attachments' => $this->hasAttachments($uid),
            ];
        }

        return $messages;
    }

    /**
     * Busca mensagens recebidas de um remetente específico (por endereço).
     * @return array Lista resumida (uid, subject, from, from_email, date)
     */
    public function searchFrom($email, $limit = 50)
    {
        if (!$this->connection) return [];

        $uids = imap_search($this->connection, 'FROM "' . addslashes($email) . '"', SE_UID);
        if (!$uids) return [];
        rsort($uids);
        $uids = array_slice($uids, 0, $limit);

        $messages = [];
        foreach ($uids as $uid) {
            $headerInfo = @imap_headerinfo($this->connection, imap_msgno($this->connection, $uid));
            $overview = @imap_fetch_overview($this->connection, (string)$uid, FT_UID);
            if (!$headerInfo || empty($overview)) continue;
            $ov = $overview[0];
            $messages[] = [
                'uid' => $uid,
                'subject' => isset($ov->subject) ? $this->decodeMime($ov->subject) : '(Sem assunto)',
                'from' => isset($headerInfo->from[0]) ? $this->formatAddress($headerInfo->from[0]) : '—',
                'from_email' => isset($headerInfo->from[0]) ? ($headerInfo->from[0]->mailbox . '@' . $headerInfo->from[0]->host) : '',
                'date' => ImapDateRules::toSql($ov->date ?? null, isset($ov->udate) ? (int) $ov->udate : null),
            ];
        }
        return $messages;
    }

    /**
     * Busca respostas recentes para a DETECÇÃO por cabeçalho.
     *
     * Retorna as mensagens com UID acima de $minUid (cursor incremental — evita
     * varrer a caixa inteira e reprocessar), já com os cabeçalhos necessários
     * para casar a resposta com o envio (In-Reply-To/References/Reply-To/To) e
     * para filtrar ruído (Auto-Submitted/Precedence/Content-Type/From/Subject),
     * além de um trecho do corpo (snippet) para alimentar a triagem por IA.
     *
     * @param int $minUid processa só UIDs > este (0 = pega os mais recentes)
     * @param int $limit  teto de mensagens por execução
     * @return array lista de mensagens (ver chaves abaixo)
     */
    public function fetchRepliesSince($minUid = 0, $limit = 50)
    {
        if (!$this->connection) return [];

        // Todos os UIDs da caixa; filtramos pelo cursor em PHP (portável entre
        // servidores — nem todo IMAP aceita busca por faixa de UID de forma igual).
        if ($this->allUids === null) {
            $this->allUids = imap_search($this->connection, 'ALL', SE_UID) ?: [];
            sort($this->allUids); // crescente: processa do mais antigo p/ o mais novo após o cursor
        }
        $uids = $this->allUids;
        if (!$uids) return [];

        if ($minUid > 0) {
            $uids = array_values(array_filter($uids, fn($u) => (int)$u > (int)$minUid));
        } else {
            // Primeira execução (sem cursor): considera só os mais recentes.
            $uids = array_slice($uids, -$limit);
        }
        $uids = array_slice($uids, 0, $limit);

        $messages = [];
        foreach ($uids as $uid) {
            $this->lastScannedUid = max($this->lastScannedUid, (int) $uid);
            $rawHeader = @imap_fetchheader($this->connection, $uid, FT_UID);
            $overview = @imap_fetch_overview($this->connection, (string) $uid, FT_UID);
            if (empty($overview)) continue;
            $ov = $overview[0];

            $h = $this->parseHeaders($rawHeader ?: '');

            $fromEmail = '';
            if (isset($ov->from)) {
                if (preg_match('/<([^>]+)>/', $ov->from, $mm)) $fromEmail = strtolower(trim($mm[1]));
                elseif (filter_var(trim($ov->from), FILTER_VALIDATE_EMAIL)) $fromEmail = strtolower(trim($ov->from));
            }
            if ($fromEmail === '' && !empty($h['from'])) {
                if (preg_match('/<([^>]+)>/', $h['from'], $mm)) $fromEmail = strtolower(trim($mm[1]));
            }

            $messages[] = [
                'uid' => (int) $uid,
                'from_email' => $fromEmail,
                'from' => $h['from'] ?? ($ov->from ?? ''),
                'to' => $h['to'] ?? ($ov->to ?? ''),
                'reply_to' => $h['reply-to'] ?? '',
                'delivered_to' => $h['delivered-to'] ?? '',
                'subject' => isset($ov->subject) ? $this->decodeMime($ov->subject) : ($h['subject'] ?? ''),
                'date' => ImapDateRules::toSql($ov->date ?? null, isset($ov->udate) ? (int) $ov->udate : null),
                'message_id' => $h['message-id'] ?? '',
                'in_reply_to' => $h['in-reply-to'] ?? '',
                'references' => $h['references'] ?? '',
                'auto_submitted' => $h['auto-submitted'] ?? '',
                'precedence' => $h['precedence'] ?? '',
                'x_autoreply' => $h['x-autoreply'] ?? '',
                'x_autorespond' => $h['x-autorespond'] ?? '',
                'content_type' => $h['content-type'] ?? '',
                'x_failed_recipients' => $h['x-failed-recipients'] ?? '',
            ];
        }
        return $messages;
    }

    /** Maior UID já percorrido por fetchRepliesSince (inclui os que não deu para ler). */
    public function lastScannedUid(): int
    {
        return $this->lastScannedUid;
    }

    /**
     * Próximo UID que o servidor vai usar (0 = não informou). Nunca diminui na mesma
     * caixa: se for menor ou igual a um UID já lido, a caixa foi recriada.
     */
    public function uidNext(): int
    {
        if (!$this->connection) return 0;
        $st = @imap_status($this->connection, $this->buildMailboxString(), SA_UIDNEXT);
        return $st ? (int) ($st->uidnext ?? 0) : 0;
    }

    /**
     * Texto de uma notificação de falha de entrega (bounce): as partes de texto
     * decodificadas mais o corpo cru (onde ficam "Final-Recipient", "Status" e o
     * cabeçalho do e-mail original com o nosso Message-ID). Não marca como lida.
     */
    public function fetchBounceText($uid, $maxLen = 200000)
    {
        if (!$this->connection) return '';
        try {
            $structure = @imap_fetchstructure($this->connection, $uid, FT_UID);
            $tmp = ['body_html' => '', 'body_text' => '', 'attachments' => []];
            if ($structure) $this->extractParts($structure, $uid, $tmp);
            $decoded = trim($tmp['body_text']) !== '' ? $tmp['body_text'] : EmailThreadRules::htmlToText((string) $tmp['body_html']);
            $raw = (string) @imap_body($this->connection, $uid, FT_UID | FT_PEEK);
            return mb_substr($decoded . "\n\n" . $raw, 0, $maxLen);
        } catch (\Throwable $e) {
            return '';
        }
    }

    /**
     * Lê um trecho de texto (snippet) do corpo de uma mensagem por UID, sem
     * marcar como lida. Prioriza texto puro; se só houver HTML, remove as tags.
     */
    public function fetchSnippet($uid, $maxLen = 500)
    {
        if (!$this->connection) return '';
        try {
            $msgno = imap_msgno($this->connection, $uid);
            if (!$msgno) return '';
            $structure = @imap_fetchstructure($this->connection, $uid, FT_UID);
            $tmp = ['body_html' => '', 'body_text' => '', 'attachments' => []];
            if ($structure) $this->extractParts($structure, $uid, $tmp);
            $text = trim($tmp['body_text']) !== '' ? $tmp['body_text'] : strip_tags($tmp['body_html']);
            // Corta a citação da mensagem anterior (linhas iniciadas por ">").
            $lines = preg_split('/\r\n|\r|\n/', (string) $text);
            $clean = [];
            foreach ($lines as $ln) {
                $t = trim($ln);
                if ($t === '' ) continue;
                if (strpos($t, '>') === 0) break; // começou a citação → para
                if (preg_match('/^On .+wrote:$/i', $t) || preg_match('/^Em .+escreveu:$/i', $t)) break;
                $clean[] = $t;
            }
            $snippet = trim(implode(' ', $clean));
            if ($snippet === '') $snippet = trim((string) $text);
            return mb_substr($snippet, 0, $maxLen);
        } catch (\Throwable $e) {
            return '';
        }
    }

    /**
     * Texto completo que o remetente escreveu (com as quebras de linha), sem a
     * citação do e-mail anterior. Guardado no histórico de e-mails do lead.
     * Não marca como lida.
     */
    public function fetchReplyText($uid, $maxLen = EmailThreadRules::REPLY_MAX)
    {
        if (!$this->connection) return '';
        try {
            $structure = @imap_fetchstructure($this->connection, $uid, FT_UID);
            $tmp = ['body_html' => '', 'body_text' => '', 'attachments' => []];
            if ($structure) $this->extractParts($structure, $uid, $tmp);
            $text = trim($tmp['body_text']) !== '' ? $tmp['body_text'] : EmailThreadRules::htmlToText((string) $tmp['body_html']);
            return EmailThreadRules::replyText((string) $text, $maxLen);
        } catch (\Throwable $e) {
            return '';
        }
    }

    /**
     * Parseia cabeçalhos crus de e-mail (imap_fetchheader) num mapa
     * chave-minúscula → valor, tratando dobra de linha (folding).
     */
    private function parseHeaders($raw)
    {
        $out = [];
        if ($raw === '') return $out;
        // Junta linhas continuadas (folding: linha seguinte começa com espaço/TAB).
        $raw = preg_replace('/\r\n[ \t]+/', ' ', $raw);
        foreach (preg_split('/\r\n|\n/', $raw) as $line) {
            $pos = strpos($line, ':');
            if ($pos === false) continue;
            $key = strtolower(trim(substr($line, 0, $pos)));
            $val = trim(substr($line, $pos + 1));
            if ($key === '') continue;
            // Se o header repetir, mantém o primeiro (ex.: Received aparece várias vezes).
            if (!isset($out[$key])) $out[$key] = MailTextRules::toUtf8($val);
        }
        return $out;
    }

    /**
     * Retorna o total de e-mails na caixa.
     */
    public function getTotal($search = null)
    {
        if (!$this->connection) return 0;

        if ($search) {
            $uids = imap_search($this->connection, $search, SE_UID);
            return $uids ? count($uids) : 0;
        }

        $check = imap_check($this->connection);
        return $check ? $check->Nmsgs : 0;
    }

    /**
     * Lê o corpo completo de um e-mail por UID.
     * @return array Com subject, from, to, cc, date, body_html, body_text, attachments
     */
    public function readMessage($uid)
    {
        if (!$this->connection) return null;

        $msgno = imap_msgno($this->connection, $uid);
        if (!$msgno) return null;

        $headerInfo = @imap_headerinfo($this->connection, $msgno) ?: new \stdClass();
        $structure = @imap_fetchstructure($this->connection, $uid, FT_UID);

        $result = [
            'uid' => $uid,
            'subject' => isset($headerInfo->subject) ? $this->decodeMime($headerInfo->subject) : '(Sem assunto)',
            'from' => isset($headerInfo->from[0]) ? $this->formatAddress($headerInfo->from[0]) : '—',
            'from_email' => isset($headerInfo->from[0]) ? MailTextRules::toUtf8(($headerInfo->from[0]->mailbox ?? '') . '@' . ($headerInfo->from[0]->host ?? '')) : '',
            'to' => $this->formatAddressList($headerInfo->to ?? []),
            'cc' => $this->formatAddressList($headerInfo->cc ?? []),
            'date' => ImapDateRules::toSql($headerInfo->date ?? null, isset($headerInfo->udate) ? (int) $headerInfo->udate : null),
            'body_html' => '',
            'body_text' => '',
            'attachments' => [],
        ];

        // Extrair corpo e anexos
        if ($structure) {
            $this->extractParts($structure, $uid, $result);
        } else {
            // O servidor não descreveu a mensagem: mostra o texto como veio.
            $result['body_text'] = MailTextRules::toUtf8(@imap_body($this->connection, $uid, FT_UID | FT_PEEK));
        }

        // Marcar como lido
        imap_setflag_full($this->connection, (string)$uid, '\\Seen', ST_UID);

        return $result;
    }

    /**
     * Exclui um e-mail (move para a lixeira quando possível, senão marca \Deleted e expunge).
     * @return bool
     */
    public function deleteMessage($uid)
    {
        if (!$this->connection) return false;

        // Tenta mover para a pasta de lixeira mais comum
        $trash = $this->findMailbox(['Trash', 'Lixeira', 'Deleted', 'Deleted Items', 'Papeleira']);
        if ($trash) {
            $moved = @imap_mail_move($this->connection, (string)$uid, $trash, CP_UID);
            if ($moved) {
                imap_expunge($this->connection);
                return true;
            }
        }

        // Fallback: marca como apagado e expurga
        $ok = @imap_delete($this->connection, (string)$uid, FT_UID);
        if ($ok) imap_expunge($this->connection);
        return (bool)$ok;
    }

    /**
     * Arquiva um e-mail movendo-o para a pasta de arquivo.
     * @return bool|string true, ou string de erro amigável.
     */
    public function archiveMessage($uid)
    {
        if (!$this->connection) return false;

        $archive = $this->findMailbox(['Archive', 'Arquivo', 'Arquivados', 'All Mail', '[Gmail]/All Mail', 'Todos']);
        if (!$archive) {
            // Cria uma pasta "Archive" se não existir
            $ref = '{' . $this->host . ':' . $this->port . '}';
            if (@imap_createmailbox($this->connection, imap_utf7_encode($ref . 'Archive'))) {
                @imap_subscribe($this->connection, imap_utf7_encode($ref . 'Archive'));
                $archive = 'Archive';
            }
        }
        if (!$archive) return 'Não foi possível localizar/criar a pasta de arquivo nesta conta.';

        $moved = @imap_mail_move($this->connection, (string)$uid, $archive, CP_UID);
        if ($moved) {
            imap_expunge($this->connection);
            return true;
        }
        return 'Falha ao arquivar o e-mail.';
    }

    /**
     * Procura, entre as caixas existentes, a primeira cujo nome bata com a lista de candidatos.
     * @return string|null nome da pasta (sem o prefixo do servidor) ou null
     */
    private function findMailbox(array $candidates)
    {
        $ref = '{' . $this->host . ':' . $this->port . '}';
        $list = @imap_list($this->connection, $ref, '*');
        if (!$list) return null;

        foreach ($list as $box) {
            $name = str_replace($ref, '', $box);
            $decoded = imap_utf7_decode($name);
            foreach ($candidates as $cand) {
                if (strcasecmp($decoded, $cand) === 0 || strcasecmp($name, $cand) === 0) {
                    return $name;
                }
            }
        }
        return null;
    }

    /**
     * Fecha a conexão IMAP.
     */
    public function disconnect()
    {
        if ($this->connection) {
            imap_close($this->connection);
            $this->connection = null;
        }
    }

    public function __destruct()
    {
        $this->disconnect();
    }

    // --- Métodos privados ---

    private function buildMailboxString($folder = 'INBOX')
    {
        // Validação de certificado TLS. Por padrão validamos (mais seguro).
        // Servidores com certificado self-signed podem exigir o modo relaxado:
        // ative o setting 'imap_allow_self_signed' = 1 em Configurações.
        $allowSelfSigned = false;
        try {
            $allowSelfSigned = (bool) Config::get('imap_allow_self_signed');
        } catch (\Throwable $e) {
            $allowSelfSigned = false;
        }
        $certFlag = $allowSelfSigned ? '/novalidate-cert' : '/validate-cert';

        if ($this->encryption === 'ssl') {
            $flags = '/imap/ssl' . $certFlag;
        } elseif ($this->encryption === 'tls') {
            $flags = '/imap/tls' . $certFlag;
        } else {
            $flags = '/imap/notls';
        }

        return '{' . $this->host . ':' . $this->port . $flags . '}' . $folder;
    }

    private function extractParts($structure, $uid, &$result, $partNumber = '')
    {
        // Mensagem simples (não multipart)
        if (empty($structure->parts)) {
            // E-mail que é só um arquivo (ex.: PDF): é anexo, não texto.
            if (($structure->type ?? 0) > 1) {
                $result['attachments'][] = [
                    'filename' => $this->getPartFilename($structure) ?: 'anexo',
                    'size' => $structure->bytes ?? 0,
                    'part' => $partNumber ?: '1',
                    'type' => $structure->type,
                    'subtype' => $structure->subtype ?? '',
                ];
                return;
            }
            $body = $this->fetchPart($uid, $partNumber ?: '1');
            $body = $this->decodePart($body, $structure->encoding ?? 0);
            $body = $this->convertCharset($body, $structure);

            if (strtoupper($structure->subtype ?? '') === 'HTML') {
                $result['body_html'] = $body;
            } else {
                $result['body_text'] = $body;
            }
            return;
        }

        // Multipart
        foreach ($structure->parts as $i => $part) {
            $num = $partNumber ? ($partNumber . '.' . ($i + 1)) : (string)($i + 1);

            // Anexo
            $disposition = '';
            if (isset($part->disposition)) {
                $disposition = strtolower($part->disposition);
            }

            $filename = $this->getPartFilename($part);

            if ($disposition === 'attachment' || ($filename && $part->type !== 0)) {
                $result['attachments'][] = [
                    'filename' => $filename ?: ('attachment_' . ($i + 1)),
                    'size' => $part->bytes ?? 0,
                    'part' => $num,
                    'type' => $part->type ?? 0,
                    'subtype' => $part->subtype ?? '',
                ];
            } elseif ($part->type === 0) {
                // Texto (plain ou html)
                $body = $this->fetchPart($uid, $num);
                $body = $this->decodePart($body, $part->encoding ?? 0);
                $body = $this->convertCharset($body, $part);

                if (strtoupper($part->subtype ?? '') === 'HTML') {
                    $result['body_html'] .= $body;
                } else {
                    $result['body_text'] .= $body;
                }
            } elseif ($part->type === 1) {
                // Multipart aninhado
                $this->extractParts($part, $uid, $result, $num);
            }
        }
    }

    private function fetchPart($uid, $partNumber)
    {
        // FT_PEEK: ler o corpo não marca como lido. A leitura automática das
        // respostas (cron) não pode "apagar" o não lido da caixa do usuário;
        // abrir o e-mail na Caixa de entrada marca como lido em readMessage().
        return imap_fetchbody($this->connection, $uid, $partNumber, FT_UID | FT_PEEK);
    }

    private function decodePart($data, $encoding)
    {
        switch ($encoding) {
            case 0: // 7BIT
            case 1: // 8BIT
                return $data;
            case 2: // BINARY
                return $data;
            case 3: // BASE64
                return base64_decode($data);
            case 4: // QUOTED-PRINTABLE
                return quoted_printable_decode($data);
            default:
                return $data;
        }
    }

    private function convertCharset($text, $part)
    {
        $charset = null;
        if (!empty($part->parameters)) {
            foreach ($part->parameters as $param) {
                if (strtolower($param->attribute) === 'charset') {
                    $charset = (string) $param->value;
                    break;
                }
            }
        }

        return MailTextRules::toUtf8($text, $charset);
    }

    private function getPartFilename($part)
    {
        $filename = null;

        // Verifica dparameters (Content-Disposition)
        if (!empty($part->dparameters)) {
            foreach ($part->dparameters as $param) {
                if (strtolower($param->attribute) === 'filename') {
                    $filename = $this->decodeMime($param->value);
                    break;
                }
            }
        }

        // Verifica parameters (Content-Type)
        if (!$filename && !empty($part->parameters)) {
            foreach ($part->parameters as $param) {
                if (strtolower($param->attribute) === 'name') {
                    $filename = $this->decodeMime($param->value);
                    break;
                }
            }
        }

        return $filename;
    }

    private function hasAttachments($uid)
    {
        $structure = @imap_fetchstructure($this->connection, $uid, FT_UID);
        if (!$structure || empty($structure->parts)) return false;

        foreach ($structure->parts as $part) {
            if (isset($part->disposition) && strtolower($part->disposition) === 'attachment') {
                return true;
            }
            if ($this->getPartFilename($part) && $part->type !== 0) {
                return true;
            }
        }
        return false;
    }

    private function decodeMime($text)
    {
        $elements = @imap_mime_header_decode((string) $text);
        if (!$elements) return MailTextRules::toUtf8($text);
        $decoded = '';
        foreach ($elements as $el) {
            $decoded .= MailTextRules::toUtf8($el->text, $el->charset);
        }
        return $decoded;
    }

    private function formatAddress($addr)
    {
        $name = isset($addr->personal) ? $this->decodeMime($addr->personal) : '';
        $email = MailTextRules::toUtf8(($addr->mailbox ?? '') . '@' . ($addr->host ?? ''));
        return $name ? "{$name} <{$email}>" : $email;
    }

    private function formatAddressList($list)
    {
        if (empty($list)) return '';
        $addresses = [];
        foreach ($list as $addr) {
            $addresses[] = $this->formatAddress($addr);
        }
        return implode(', ', $addresses);
    }
}
