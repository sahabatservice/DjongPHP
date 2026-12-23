<?php
declare(strict_types=1);

namespace DjongPHP\Batteries;

use InvalidArgumentException;
use PDO;

/**
 * Native SQLite wrapper (`PDO`) with idempotent migrations and safe identifier validation.
 */
final class SQLite
{
    public readonly PDO $pdo;

    /**
     * Opens a SQLite connection (enabling WAL mode for file-backed databases and foreign key checks).
     */
    public function __construct(string $path = ':memory:')
    {
        $this->pdo = new PDO('sqlite:' . $path, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        if ($path !== ':memory:') {
            $this->pdo->exec('PRAGMA journal_mode=WAL;');
        }
        $this->pdo->exec('PRAGMA foreign_keys=ON;');
    }

    /** @param array<int, mixed> $params */
    public function execute(string $sql, array $params = []): int
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->rowCount();
    }

    /**
     * @param array<int, mixed> $params
     * @return array<int, array<string, mixed>>
     */
    public function query(string $sql, array $params = []): array
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Runs idempotent numbered SQL migrations.
     * @param array<int, array{id: string, sql: string}> $migrations
     * @return array<int, string>
     */
    public function migrate(array $migrations): array
    {
        $this->pdo->exec(
            'CREATE TABLE IF NOT EXISTS _djong_migrations (id TEXT PRIMARY KEY, applied_at DATETIME DEFAULT CURRENT_TIMESTAMP)'
        );
        $existing = array_column($this->query('SELECT id FROM _djong_migrations'), 'id');
        $applied = array_flip($existing);
        $ran = [];

        foreach ($migrations as $m) {
            if (isset($applied[$m['id']])) {
                continue;
            }
            $this->pdo->exec($m['sql']);
            $this->execute('INSERT INTO _djong_migrations (id) VALUES (?)', [$m['id']]);
            $ran[] = $m['id'];
        }
        return $ran;
    }

    /**
     * Inserts a row safely into `$table` after validating SQL identifiers.
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function insert(string $table, array $data): array
    {
        self::assertIdent($table);
        if ($data === []) {
            throw new InvalidArgumentException('Insert data must not be empty.');
        }
        $cols = array_keys($data);
        foreach ($cols as $c) {
            self::assertIdent((string) $c);
        }
        $placeholders = implode(', ', array_fill(0, count($cols), '?'));
        $sql = sprintf('INSERT INTO %s (%s) VALUES (%s)', $table, implode(', ', $cols), $placeholders);
        $this->execute($sql, array_values($data));
        return ['id' => (int) $this->pdo->lastInsertId(), ...$data];
    }

    /**
     * Validates that a table or column name is a safe ASCII SQL identifier.
     */
    private static function assertIdent(string $name): void
    {
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*\z/', $name)) {
            throw new InvalidArgumentException("Invalid SQL identifier: {$name}");
        }
    }
}
