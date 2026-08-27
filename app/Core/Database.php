<?php

declare(strict_types=1);

namespace App\Core;

use PDO;
use PDOException;
use PDOStatement;
use RuntimeException;

/**
 * Thin PDO wrapper. Every query in the application goes through here so that
 * prepared statements are the only way data reaches MySQL.
 */
final class Database
{
    private static ?Database $instance = null;

    private PDO $pdo;

    private int $transactionDepth = 0;

    private function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public static function instance(): Database
    {
        if (self::$instance === null) {
            self::$instance = new self(self::connect());
        }

        return self::$instance;
    }

    /**
     * Used by the installer, which connects before config/config.php exists.
     */
    public static function setInstance(PDO $pdo): void
    {
        self::$instance = new self($pdo);
    }

    public static function reset(): void
    {
        self::$instance = null;
    }

    private static function connect(): PDO
    {
        $host    = (string) Config::get('db.host', 'localhost');
        $port    = (int) Config::get('db.port', 3306);
        $name    = (string) Config::get('db.name', '');
        $user    = (string) Config::get('db.user', '');
        $pass    = (string) Config::get('db.pass', '');
        $charset = (string) Config::get('db.charset', 'utf8mb4');

        return self::makeConnection($host, $port, $name, $user, $pass, $charset);
    }

    /**
     * @throws RuntimeException when the connection cannot be established.
     */
    public static function makeConnection(
        string $host,
        int $port,
        string $name,
        string $user,
        string $pass,
        string $charset = 'utf8mb4'
    ): PDO {
        $dsn = sprintf('mysql:host=%s;port=%d;charset=%s', $host, $port, $charset);
        if ($name !== '') {
            $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', $host, $port, $name, $charset);
        }

        try {
            $pdo = new PDO($dsn, $user, $pass, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
                PDO::ATTR_STRINGIFY_FETCHES  => false,
            ]);
            $pdo->exec("SET SESSION sql_mode='STRICT_TRANS_TABLES,NO_ENGINE_SUBSTITUTION'");
            $pdo->exec("SET SESSION time_zone = '+00:00'");

            return $pdo;
        } catch (PDOException $e) {
            // The raw message can contain credentials/hostnames: log it, never show it.
            Logger::error('Database connection failed', ['error' => $e->getMessage()]);
            throw new RuntimeException('Database connection failed.', 0, $e);
        }
    }

    public function pdo(): PDO
    {
        return $this->pdo;
    }

    /**
     * @param array<string|int,mixed> $params
     */
    public function query(string $sql, array $params = []): PDOStatement
    {
        try {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);

            return $stmt;
        } catch (PDOException $e) {
            Logger::error('Query failed', ['sql' => $sql, 'error' => $e->getMessage()]);
            throw $e;
        }
    }

    /**
     * @param array<string|int,mixed> $params
     * @return array<string,mixed>|null
     */
    public function selectOne(string $sql, array $params = []): ?array
    {
        $row = $this->query($sql, $params)->fetch();

        return $row === false ? null : $row;
    }

    /**
     * @param array<string|int,mixed> $params
     * @return list<array<string,mixed>>
     */
    public function select(string $sql, array $params = []): array
    {
        /** @var list<array<string,mixed>> $rows */
        $rows = $this->query($sql, $params)->fetchAll();

        return $rows;
    }

    /**
     * @param array<string|int,mixed> $params
     */
    public function scalar(string $sql, array $params = []): mixed
    {
        $value = $this->query($sql, $params)->fetchColumn();

        return $value === false ? null : $value;
    }

    /**
     * @param array<string,mixed> $data
     */
    public function insert(string $table, array $data): int
    {
        $columns      = array_keys($data);
        $placeholders = array_map(static fn (string $c): string => ':' . $c, $columns);
        $sql          = sprintf(
            'INSERT INTO `%s` (`%s`) VALUES (%s)',
            $table,
            implode('`, `', $columns),
            implode(', ', $placeholders)
        );
        $this->query($sql, $this->bindable($data));

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * INSERT ... ON DUPLICATE KEY UPDATE. Used for idempotent writes.
     *
     * @param array<string,mixed> $data
     * @param list<string>        $updateColumns
     */
    public function upsert(string $table, array $data, array $updateColumns): int
    {
        $columns      = array_keys($data);
        $placeholders = array_map(static fn (string $c): string => ':' . $c, $columns);
        $updates      = [];
        foreach ($updateColumns as $column) {
            $updates[] = sprintf('`%s` = VALUES(`%s`)', $column, $column);
        }
        $sql = sprintf(
            'INSERT INTO `%s` (`%s`) VALUES (%s) ON DUPLICATE KEY UPDATE %s',
            $table,
            implode('`, `', $columns),
            implode(', ', $placeholders),
            implode(', ', $updates)
        );
        $stmt = $this->query($sql, $this->bindable($data));

        return $stmt->rowCount();
    }

    /**
     * @param array<string,mixed>     $data
     * @param array<string|int,mixed> $whereParams
     */
    public function update(string $table, array $data, string $where, array $whereParams = []): int
    {
        $sets = [];
        foreach (array_keys($data) as $column) {
            $sets[] = sprintf('`%s` = :set_%s', $column, $column);
        }
        $params = [];
        foreach ($data as $column => $value) {
            $params['set_' . $column] = $value;
        }
        $sql  = sprintf('UPDATE `%s` SET %s WHERE %s', $table, implode(', ', $sets), $where);
        $stmt = $this->query($sql, $this->bindable($params) + $whereParams);

        return $stmt->rowCount();
    }

    /**
     * @param array<string|int,mixed> $params
     */
    public function delete(string $table, string $where, array $params = []): int
    {
        $stmt = $this->query(sprintf('DELETE FROM `%s` WHERE %s', $table, $where), $params);

        return $stmt->rowCount();
    }

    public function beginTransaction(): void
    {
        if ($this->transactionDepth === 0) {
            $this->pdo->beginTransaction();
        } else {
            $this->pdo->exec('SAVEPOINT trx_' . $this->transactionDepth);
        }
        $this->transactionDepth++;
    }

    public function commit(): void
    {
        if ($this->transactionDepth === 0) {
            return;
        }
        $this->transactionDepth--;
        if ($this->transactionDepth === 0) {
            $this->pdo->commit();
        } else {
            $this->pdo->exec('RELEASE SAVEPOINT trx_' . $this->transactionDepth);
        }
    }

    public function rollBack(): void
    {
        if ($this->transactionDepth === 0) {
            return;
        }
        $this->transactionDepth--;
        if ($this->transactionDepth === 0) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
        } else {
            $this->pdo->exec('ROLLBACK TO SAVEPOINT trx_' . $this->transactionDepth);
        }
    }

    /**
     * Run a closure inside a transaction, rolling back on any exception.
     *
     * @template T
     * @param  callable(Database):T $callback
     * @return T
     */
    public function transaction(callable $callback): mixed
    {
        $this->beginTransaction();
        try {
            $result = $callback($this);
            $this->commit();

            return $result;
        } catch (\Throwable $e) {
            $this->rollBack();
            throw $e;
        }
    }

    public function tableExists(string $table): bool
    {
        $row = $this->selectOne(
            'SELECT COUNT(*) AS c FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?',
            [$table]
        );

        return (int) ($row['c'] ?? 0) > 0;
    }

    /**
     * Casts values PDO cannot bind natively (bool, DateTime, arrays).
     *
     * @param  array<string,mixed> $data
     * @return array<string,mixed>
     */
    private function bindable(array $data): array
    {
        foreach ($data as $key => $value) {
            if (is_bool($value)) {
                $data[$key] = $value ? 1 : 0;
            } elseif ($value instanceof \DateTimeInterface) {
                $data[$key] = $value->format('Y-m-d H:i:s');
            } elseif (is_array($value)) {
                $data[$key] = json_encode($value, JSON_UNESCAPED_SLASHES);
            }
        }

        return $data;
    }
}
