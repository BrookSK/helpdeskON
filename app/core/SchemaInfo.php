<?php
/**
 * Consulta (com cache por requisição) se uma coluna existe no banco atual.
 *
 * Usado por recursos que dependem de migrations novas: o código continua
 * funcionando (sem gravar o campo novo) enquanto a migration não for aplicada
 * no servidor. Mesmo padrão já usado em LeadResolver::hasLinkedinColumn.
 */
class SchemaInfo
{
    private static $cache = [];

    public static function hasColumn(string $table, string $column): bool
    {
        $key = strtolower($table . '.' . $column);
        if (array_key_exists($key, self::$cache)) return self::$cache[$key];
        try {
            // SHOW COLUMNS só exige acesso à própria tabela (em produção o usuário do
            // banco pode não ter acesso ao information_schema).
            $name = preg_replace('/[^A-Za-z0-9_]/', '', $table);
            $found = false;
            foreach (Database::getInstance()->fetchAll("SHOW COLUMNS FROM `{$name}`") as $r) {
                if (strcasecmp((string) $r['Field'], $column) === 0) { $found = true; break; }
            }
            self::$cache[$key] = $found;
        } catch (\Throwable $e) {
            self::$cache[$key] = false;
        }
        return self::$cache[$key];
    }

    /** Limpa o cache (testes que criam/derrubam colunas). */
    public static function reset(): void
    {
        self::$cache = [];
    }
}
