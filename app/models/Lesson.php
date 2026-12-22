<?php

class Lesson
{
    private $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public static function storageDir(): string
    {
        return BASE_PATH . '/storage/lessons';
    }

    public function all(): array
    {
        return $this->db->fetchAll(
            "SELECT l.*, u.name AS author FROM lessons l LEFT JOIN users u ON u.id = l.created_by
             ORDER BY COALESCE(l.category, ''), l.created_at DESC"
        );
    }

    public function findById(int $id): ?array
    {
        return $this->db->fetch('SELECT * FROM lessons WHERE id = ?', [$id]) ?: null;
    }

    public function create(array $data): int
    {
        return (int) $this->db->insert('lessons', $data);
    }

    public function delete(int $id): void
    {
        $row = $this->findById($id);
        if (!$row) return;
        if ($row['kind'] === 'file' && $row['file_path']) {
            @unlink(self::storageDir() . '/' . basename($row['file_path']));
        }
        $this->db->delete('lessons', 'id = ?', [$id]);
    }
}
