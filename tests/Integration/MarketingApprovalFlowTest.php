<?php
namespace Tests\Integration;

use Config;
use Database;
use MarketingApprovalNotifier;
use MarketingController;
use MarketingItem;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use ZernioAccount;
use ZernioApi;
use ZernioConnection;

/**
 * Aprovação em segundo plano, avisos aos administradores e lembrete, contra
 * helpdesk_on_test. WhatsApp e Zernio são simulados: nada sai para fora.
 */
final class MarketingApprovalFlowTest extends TestCase
{
    private Database $db;
    private MarketingItem $items;
    private int $mkt;
    private int $admin;
    private int $adminSemFone;
    private int $connId;
    private int $accId;
    private array $itemIds = [];
    private array $files = [];
    private array $sent = [];
    private array $settings = [];
    private array $session = [];

    protected function setUp(): void
    {
        $cfg = require BASE_PATH . '/config/database.php';
        if (($cfg['database'] ?? null) !== 'helpdesk_on_test') $this->markTestSkipped('Banco de teste não configurado.');
        if (!defined('PUBLIC_PATH')) define('PUBLIC_PATH', BASE_PATH . '/public');
        $this->db = Database::getInstance();
        foreach (['marketing_approval_recipients', 'marketing_approval_reminders'] as $k) {
            $this->settings[$k] = $this->db->fetch('SELECT setting_value FROM settings WHERE setting_key = ?', [$k]);
        }
        Config::set('marketing_approval_recipients', '');
        Config::set('marketing_approval_reminders', '1');
        $this->session = $_SESSION ?? [];
        $this->items = new MarketingItem();
        $u = uniqid();
        $mk = fn($role, $phone) => (int) $this->db->insert('users', [
            'name' => "{$role} {$u}", 'email' => "apr_{$role}_" . uniqid() . '@example.test', 'password' => 'x', 'role' => $role, 'phone' => $phone, 'is_active' => 1,
        ]);
        $this->mkt = $mk('marketing', null);
        $this->admin = $mk('super_admin', '5500' . random_int(100000000, 999999999));
        $this->adminSemFone = $mk('super_admin', null);
        $this->connId = (new ZernioConnection())->create('Zernio ' . $u, 'sk_' . $u);
        $this->accId = (new ZernioAccount())->upsertRemote($this->connId, ['zernio_account_id' => 'a_' . $u, 'platform' => 'instagram', 'display_name' => 'ON', 'username' => 'on', 'is_active' => 1]);
    }

    protected function tearDown(): void
    {
        ZernioApi::setTransport(null);
        $_SESSION = $this->session;
        foreach ($this->settings as $k => $row) {
            if ($row) Config::set($k, $row['setting_value']); else $this->db->delete('settings', 'setting_key = ?', [$k]);
        }
        Config::reload();
        foreach ($this->itemIds as $id) $this->db->delete('marketing_items', 'id = ?', [$id]);
        $this->db->delete('zernio_connections', 'id = ?', [$this->connId]);
        foreach ([$this->mkt, $this->admin, $this->adminSemFone] as $id) {
            $this->db->delete('notifications', 'user_id = ?', [$id]);
            $this->db->delete('users', 'id = ?', [$id]);
        }
        foreach ($this->files as $f) @unlink($f);
    }

    private function item(array $o = []): int
    {
        $id = (int) $this->items->create($o + [
            'title' => 'Post ' . uniqid(), 'created_by' => $this->mkt, 'assigned_to' => $this->mkt, 'status' => 'aguardando_aprovacao',
            'post_type' => 'image', 'zernio_account_id' => $this->accId, 'scheduled_at' => '2099-01-02 10:00:00',
        ]);
        return $this->itemIds[] = $id;
    }

    private function anexo(int $id): void
    {
        $rel = 'uploads/marketing/aprtest_' . uniqid() . '.jpg';
        @mkdir(PUBLIC_PATH . '/uploads/marketing', 0755, true);
        file_put_contents(PUBLIC_PATH . '/' . $rel, 'fake');
        $this->files[] = PUBLIC_PATH . '/' . $rel;
        $this->items->addAttachment(['item_id' => $id, 'user_id' => $this->mkt, 'file_name' => 'a.jpg', 'file_path' => $rel, 'file_type' => 'image/jpeg', 'file_size' => 4]);
    }

    private function notifier(): MarketingApprovalNotifier
    {
        return new MarketingApprovalNotifier(function ($phone, $msg) { $this->sent[$phone][] = $msg; return true; });
    }

    private function phone(): string
    {
        return $this->db->fetch('SELECT phone FROM users WHERE id = ?', [$this->admin])['phone'];
    }

    private function call(MarketingController $c, string $method, array $args = [])
    {
        $m = new ReflectionMethod($c, $method);
        return $m->invokeArgs($c, $args);
    }

    private function asAdmin(): MarketingController
    {
        $_SESSION = ['user_id' => $this->admin, 'user_name' => 'Adm', 'user_email' => 'x', 'user_role' => 'super_admin'];
        return new MarketingController();
    }

    public function testEnvioAvisaOsAdministradoresComTelefoneEComLink(): void
    {
        $id = $this->item();
        $this->notifier()->notifyRequest([$this->items->findById($id)], ['id' => $this->mkt, 'name' => 'Evelyn']);
        $msg = $this->sent[$this->phone()][0] ?? '';
        $this->assertStringContainsString('Evelyn enviou um post para aprovação', $msg);
        $this->assertStringContainsString("marketing/review/{$id}", $msg);
        $this->assertArrayNotHasKey('', $this->sent);
    }

    public function testQuemEnviouNaoRecebe(): void
    {
        $this->notifier()->notifyRequest([$this->items->findById($this->item())], ['id' => $this->admin, 'name' => 'Adm']);
        $this->assertArrayNotHasKey($this->phone(), $this->sent);
    }

    public function testDoisAdministradoresComOMesmoNumeroRecebemUmaVez(): void
    {
        $this->db->update('users', ['phone' => '+' . $this->phone()], 'id = ?', [$this->adminSemFone]);
        $this->notifier()->notifyRequest([$this->items->findById($this->item())], ['id' => $this->mkt, 'name' => 'Evelyn']);
        $this->assertSame(1, count($this->sent[$this->phone()] ?? []) + count($this->sent['+' . $this->phone()] ?? []));
    }

    public function testVariosPostsUmaMensagemSo(): void
    {
        $its = [$this->items->findById($this->item()), $this->items->findById($this->item())];
        $this->notifier()->notifyRequest($its, ['id' => $this->mkt, 'name' => 'Evelyn']);
        $this->assertCount(1, $this->sent[$this->phone()]);
        $this->assertStringContainsString('2 posts', $this->sent[$this->phone()][0]);
    }

    public function testLembreteSaiUmaVezPorDiaESoParaPendentes(): void
    {
        $dia = date('Y-m-d');
        $amanha = date('Y-m-d', strtotime('+1 day'));
        $a = $this->item(['title' => 'Pendente amanhã ' . uniqid(), 'scheduled_at' => "{$amanha} 10:00:00"]);
        $b = $this->item(['title' => 'Aprovado amanhã ' . uniqid(), 'scheduled_at' => "{$amanha} 10:00:00", 'status' => 'agendado']);
        $now = "{$dia} 09:00:00";

        $this->notifier()->runReminders($now);
        $msg = $this->sent[$this->phone()][0];
        $this->assertStringContainsString($this->items->findById($a)['title'], $msg);
        $this->assertStringNotContainsString($this->items->findById($b)['title'], $msg);
        $this->assertContains('reminded', array_column($this->items->getHistory($a), 'action'));

        $this->notifier()->runReminders("{$dia} 15:00:00");
        $this->assertCount(1, $this->sent[$this->phone()], 'não repete no mesmo dia');
    }

    public function testLembreteDesligadoOuForaDoHorarioNaoSai(): void
    {
        $this->item(['scheduled_at' => date('Y-m-d', strtotime('+1 day')) . ' 10:00:00']);
        $this->notifier()->runReminders(date('Y-m-d') . ' 06:00:00');
        Config::set('marketing_approval_reminders', '0');
        $this->notifier()->runReminders(date('Y-m-d') . ' 09:00:00');
        $this->assertSame([], $this->sent);
    }

    public function testAprovarNaoChamaAZernioAntesDeResponderENaoAprovaDuasVezes(): void
    {
        $calls = 0;
        ZernioApi::setTransport(function () use (&$calls) { $calls++; return ['http' => 500, 'body' => '{}']; });
        $c = $this->asAdmin();
        $id = $this->item();
        $this->anexo($id);
        $item = $this->items->findById($id);

        $this->assertTrue($this->call($c, 'approveItemInternal', [$item, false]));
        $this->assertSame(0, $calls);
        $this->assertSame('aprovado', $this->items->findById($id)['status']);
        $this->assertFalse($this->call($c, 'approveItemInternal', [$item, false]), 'segundo clique');

        $this->call($c, 'runDeferred');
        $this->assertGreaterThan(0, $calls);
        $this->assertSame('falhou', $this->items->findById($id)['status']);
        $n = $this->db->fetchAll("SELECT title FROM notifications WHERE user_id = ?", [$this->admin]);
        $this->assertContains('Falha ao publicar', array_column($n, 'title'));
    }

    public function testAjustesPedidosDuranteOEnvioCancelamOPostNaZernio(): void
    {
        $c = $this->asAdmin();
        $id = $this->item();
        $this->anexo($id);
        $methods = [];
        ZernioApi::setTransport(function ($method, $url) use (&$methods, $id) {
            $methods[] = $method;
            if ($method === 'POST' && str_ends_with((string) parse_url($url, PHP_URL_PATH), '/posts')) {
                $this->items->update($id, ['status' => 'em_producao', 'review_notes' => 'trocar a arte']);
                return ['http' => 201, 'body' => json_encode(['post' => ['_id' => 'p1', 'status' => 'scheduled']])];
            }
            return ['http' => 200, 'body' => json_encode(['uploadUrl' => 'https://up.example/x', 'id' => 'up1', 'url' => 'https://cdn.example/x.jpg'])];
        });
        $this->call($c, 'approveItemInternal', [$this->items->findById($id), false]);
        $this->call($c, 'runDeferred');

        $it = $this->items->findById($id);
        $this->assertSame('em_producao', $it['status']);
        $this->assertNull($it['zernio_post_id']);
        $this->assertSame('DELETE', end($methods), 'o post criado é cancelado');
    }

    public function testAprovadoInterrompidoEReenviado(): void
    {
        $old = $this->item(['status' => 'aprovado', 'approved_at' => date('Y-m-d H:i:s', time() - 3600)]);
        $new = $this->item(['status' => 'aprovado', 'approved_at' => date('Y-m-d H:i:s')]);
        $ids = array_map('intval', array_column($this->items->getStuckApproved(date('Y-m-d H:i:s', time() - 1800), date('Y-m-d H:i:s')), 'id'));
        $this->assertContains($old, $ids);
        $this->assertNotContains($new, $ids);
    }

    public function testEnderecoPedidoAntesDoLoginSoAceitaCaminhoInterno(): void
    {
        $m = new ReflectionMethod(\Controller::class, 'internalPath');
        $this->assertSame('marketing/review/5?from=aprovacoes', $m->invoke(null, ['url' => 'marketing/review/5', 'from' => 'aprovacoes']));
        foreach (['https://evil.test', '//evil.test', 'login', 'dashboard', '', '../x'] as $bad) {
            $this->assertNull($m->invoke(null, ['url' => $bad]) , $bad);
        }
    }
}
