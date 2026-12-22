<?php

/**
 * Área de Aulas: vídeos e materiais grandes, só para super admin.
 * Arquivo vai em partes (chunk) para storage/lessons (fora do public) e é servido por aqui, com Range.
 */
class LessonsController extends Controller
{
    private $lessons;

    public function __construct()
    {
        $this->lessons = new Lesson();
    }

    public function index()
    {
        $this->requireSuperAdmin();
        $this->view('lessons/index', ['user' => $this->currentUser(), 'lessons' => $this->lessons->all()]);
    }

    /** Recebe uma parte do arquivo (POST: csrf_token, upload_id, index, total, chunk). */
    public function chunk()
    {
        $this->requireSuperAdmin();
        $this->checkCsrf();
        $uid = (int) $this->currentUser()['id'];
        $id = $_POST['upload_id'] ?? '';
        $i = (int) ($_POST['index'] ?? -1);
        $total = (int) ($_POST['total'] ?? 0);

        if (!LessonRules::isValidUploadId($id) || $i < 0 || $total < 1 || $total > LessonRules::MAX_CHUNKS || $i >= $total) {
            $this->json(['success' => false, 'error' => 'Envio inválido.'], 422);
        }
        $f = $_FILES['chunk'] ?? null;
        if (!$f || $f['error'] !== UPLOAD_ERR_OK || $f['size'] > LessonRules::MAX_CHUNK_BYTES) {
            $this->json(['success' => false, 'error' => 'Parte não recebida (limite do servidor?).'], 422);
        }
        $dir = $this->tmpDir($uid, $id);
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            $this->json(['success' => false, 'error' => 'Não foi possível criar a pasta de envio.'], 500);
        }
        if (!move_uploaded_file($f['tmp_name'], $dir . '/' . $i . '.part')) {
            $this->json(['success' => false, 'error' => 'Não foi possível gravar a parte.'], 500);
        }
        $this->json(['success' => true, 'index' => $i]);
    }

    /** Junta as partes e cria a aula (POST: csrf_token, upload_id, total, filename, title, description, category). */
    public function finish()
    {
        $this->requireSuperAdmin();
        $this->checkCsrf();
        $uid = (int) $this->currentUser()['id'];
        $id = $_POST['upload_id'] ?? '';
        $total = (int) ($_POST['total'] ?? 0);
        $name = basename(trim($_POST['filename'] ?? ''));
        $title = trim($_POST['title'] ?? '');

        if (!LessonRules::isValidUploadId($id) || $total < 1 || $total > LessonRules::MAX_CHUNKS) {
            $this->json(['success' => false, 'error' => 'Envio inválido.'], 422);
        }
        if ($title === '') $this->json(['success' => false, 'error' => 'Título é obrigatório.'], 422);
        if (!LessonRules::isAllowedFile($name)) $this->json(['success' => false, 'error' => 'Tipo de arquivo não permitido.'], 422);

        $dir = $this->tmpDir($uid, $id);
        for ($i = 0; $i < $total; $i++) {
            if (!is_file($dir . '/' . $i . '.part')) {
                $this->json(['success' => false, 'error' => "Falta a parte {$i}. Envie de novo."], 422);
            }
        }

        @set_time_limit(0);
        $dest = Lesson::storageDir();
        if (!is_dir($dest) && !@mkdir($dest, 0755, true) && !is_dir($dest)) {
            $this->json(['success' => false, 'error' => 'Não foi possível criar storage/lessons.'], 500);
        }
        $stored = bin2hex(random_bytes(16)) . '.' . LessonRules::extension($name);
        $out = @fopen($dest . '/' . $stored, 'wb');
        if (!$out) $this->json(['success' => false, 'error' => 'Não foi possível gravar o arquivo.'], 500);
        for ($i = 0; $i < $total; $i++) {
            $in = fopen($dir . '/' . $i . '.part', 'rb');
            stream_copy_to_stream($in, $out);
            fclose($in);
            @unlink($dir . '/' . $i . '.part');
        }
        fclose($out);
        @rmdir($dir);

        $lessonId = $this->lessons->create([
            'title' => $title,
            'description' => trim($_POST['description'] ?? '') ?: null,
            'category' => trim($_POST['category'] ?? '') ?: null,
            'kind' => 'file',
            'file_path' => $stored,
            'original_name' => $name,
            'mime_type' => LessonRules::mimeFor($name),
            'file_size' => (int) filesize($dest . '/' . $stored),
            'created_by' => $uid,
        ]);
        $this->json(['success' => true, 'id' => $lessonId]);
    }

    /** Aula por link externo (POST de formulário). */
    public function addLink()
    {
        $this->requireSuperAdmin();
        $this->checkCsrf();
        $title = trim($_POST['title'] ?? '');
        $url = LessonRules::normalizeLink($_POST['url'] ?? '');
        if ($title === '' || $url === null) {
            flash('error', 'Informe o título e um link http(s) válido.');
            $this->redirect('lessons');
        }
        $this->lessons->create([
            'title' => $title,
            'description' => trim($_POST['description'] ?? '') ?: null,
            'category' => trim($_POST['category'] ?? '') ?: null,
            'kind' => 'link',
            'external_url' => $url,
            'created_by' => (int) $this->currentUser()['id'],
        ]);
        flash('success', 'Aula adicionada.');
        $this->redirect('lessons');
    }

    /** Abre o arquivo (com Range, para pular no vídeo). ?download=1 baixa. */
    public function open($id = null)
    {
        $this->requireSuperAdmin();
        $row = $id ? $this->lessons->findById((int) $id) : null;
        if (!$row || $row['kind'] !== 'file') { http_response_code(404); echo 'Aula não encontrada.'; exit; }
        $path = Lesson::storageDir() . '/' . basename($row['file_path']);
        if (!is_file($path)) { http_response_code(404); echo 'Arquivo não encontrado no servidor.'; exit; }

        $size = (int) filesize($path);
        $range = LessonRules::parseRange($_SERVER['HTTP_RANGE'] ?? null, $size);
        if ($range === false) { http_response_code(416); header("Content-Range: bytes */{$size}"); exit; }

        session_write_close();
        @set_time_limit(0);
        while (ob_get_level() > 0) @ob_end_clean();

        $download = !empty($_GET['download']) || !LessonRules::isInlineType($row['original_name']);
        header('Content-Type: ' . LessonRules::mimeFor($row['original_name']));
        header('Accept-Ranges: bytes');
        header('X-Content-Type-Options: nosniff');
        header('Content-Disposition: ' . ($download ? 'attachment' : 'inline') . '; filename="' . rawurlencode($row['original_name']) . '"');

        [$start, $end] = $range ?? [0, $size - 1];
        if ($range) { http_response_code(206); header("Content-Range: bytes {$start}-{$end}/{$size}"); }
        header('Content-Length: ' . ($end - $start + 1));

        $fh = fopen($path, 'rb');
        fseek($fh, $start);
        $left = $end - $start + 1;
        while ($left > 0 && !feof($fh) && !connection_aborted()) {
            $buf = fread($fh, min(1048576, $left));
            echo $buf;
            $left -= strlen($buf);
            flush();
        }
        fclose($fh);
        exit;
    }

    public function delete($id = null)
    {
        $this->requireSuperAdmin();
        $this->checkCsrf();
        if ($id) $this->lessons->delete((int) $id);
        flash('success', 'Aula excluída.');
        $this->redirect('lessons');
    }

    private function tmpDir(int $uid, string $uploadId): string
    {
        return Lesson::storageDir() . '/tmp/' . $uid . '_' . $uploadId;
    }

    private function checkCsrf(): void
    {
        if (verify_csrf($_POST['csrf_token'] ?? '')) return;
        if (!empty($_FILES) || isset($_POST['upload_id'])) {
            $this->json(['success' => false, 'error' => 'Sessão expirada. Recarregue a página.'], 403);
        }
        flash('error', 'Sessão expirada. Tente de novo.');
        $this->redirect('lessons');
    }
}
