<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Database;
use App\Core\Logger;
use PDO;

/**
 * Database backup for administrators.
 *
 * Uses `mysqldump` when the host allows shell execution, and falls back to a
 * pure PHP dump otherwise (typical on locked-down shared hosting). Files land in
 * storage/backups, which is denied by the bundled .htaccess and only served
 * through an authenticated admin download route.
 */
final class BackupService
{
    private Database $db;

    public function __construct(?Database $db = null)
    {
        $this->db = $db ?? Database::instance();
    }

    /**
     * @return array{success:bool,message:string,backup_id:int,filename:string}
     */
    public function create(int $staffId): array
    {
        $directory = storage_path('backups');
        if (!is_dir($directory) && !@mkdir($directory, 0755, true)) {
            return $this->fail('The storage/backups directory could not be created.');
        }
        if (!is_writable($directory)) {
            return $this->fail('The storage/backups directory is not writable.');
        }

        $dbName   = (string) Config::get('db.name', 'database');
        $filename = sprintf('%s-%s.sql', preg_replace('/[^A-Za-z0-9_-]/', '', $dbName) ?: 'backup', gmdate('Ymd-His'));
        $path     = $directory . '/' . $filename;

        $backupId = $this->db->insert('backups', [
            'filename'   => $filename,
            'status'     => 'running',
            'created_by' => $staffId > 0 ? $staffId : null,
        ]);

        try {
            $result = $this->dumpWithMysqldump($path);
            if (!$result['success']) {
                Logger::info('mysqldump unavailable, using the PHP fallback', ['reason' => $result['message']]);
                $result = $this->dumpWithPhp($path);
            }

            if (!$result['success']) {
                $this->db->update(
                    'backups',
                    ['status' => 'failed', 'error' => substr($result['message'], 0, 500)],
                    'id = :bid',
                    ['bid' => $backupId]
                );

                return $this->fail('The backup could not be created: ' . $result['message']);
            }

            $size = (int) (@filesize($path) ?: 0);
            @chmod($path, 0640);

            $this->db->update(
                'backups',
                [
                    'status'     => 'completed',
                    'size_bytes' => $size,
                    'tables'     => $result['tables'],
                ],
                'id = :bid',
                ['bid' => $backupId]
            );

            AuditLogger::log(
                'backup.created',
                'maintenance',
                sprintf('Database backup %s created (%s, %d tables)', $filename, $this->humanSize($size), $result['tables']),
                'backup',
                $backupId,
                $staffId
            );

            return [
                'success'   => true,
                'message'   => sprintf('Backup created (%s).', $this->humanSize($size)),
                'backup_id' => $backupId,
                'filename'  => $filename,
            ];
        } catch (\Throwable $e) {
            Logger::error('Backup failed', ['error' => $e->getMessage()]);
            $this->db->update(
                'backups',
                ['status' => 'failed', 'error' => substr($e->getMessage(), 0, 500)],
                'id = :bid',
                ['bid' => $backupId]
            );

            return $this->fail('The backup failed. Check storage/logs for details.');
        }
    }

    /** @return list<array<string,mixed>> */
    public function listBackups(): array
    {
        return $this->db->select(
            'SELECT b.*, CONCAT(u.first_name," ",u.last_name) AS created_by_name
             FROM backups b LEFT JOIN users u ON u.id = b.created_by
             ORDER BY b.id DESC LIMIT 100'
        );
    }

    /**
     * @return array{path:string,filename:string}|null
     */
    public function pathFor(int $backupId): ?array
    {
        $backup = $this->db->selectOne('SELECT * FROM backups WHERE id = ? LIMIT 1', [$backupId]);
        if ($backup === null || (string) $backup['status'] !== 'completed') {
            return null;
        }

        // Defend against any path traversal that reached the database.
        $filename = basename((string) $backup['filename']);
        $path     = storage_path('backups/' . $filename);
        if (!is_file($path)) {
            return null;
        }

        return ['path' => $path, 'filename' => $filename];
    }

    /**
     * @return array{success:bool,message:string}
     */
    public function delete(int $backupId, int $staffId): array
    {
        $backup = $this->db->selectOne('SELECT * FROM backups WHERE id = ? LIMIT 1', [$backupId]);
        if ($backup === null) {
            return ['success' => false, 'message' => 'That backup record does not exist.'];
        }

        $path = storage_path('backups/' . basename((string) $backup['filename']));
        if (is_file($path)) {
            @unlink($path);
        }
        $this->db->delete('backups', 'id = ?', [$backupId]);

        AuditLogger::log(
            'backup.deleted',
            'maintenance',
            'Database backup ' . (string) $backup['filename'] . ' deleted',
            'backup',
            $backupId,
            $staffId
        );

        return ['success' => true, 'message' => 'Backup deleted.'];
    }

    /**
     * Removes backups older than the retention window. Called by cron/cleanup.
     */
    public function pruneOlderThan(int $days): int
    {
        if ($days <= 0) {
            return 0;
        }

        $rows    = $this->db->select(
            'SELECT id, filename FROM backups WHERE created_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL ? DAY)',
            [$days]
        );
        $removed = 0;

        foreach ($rows as $row) {
            $path = storage_path('backups/' . basename((string) $row['filename']));
            if (is_file($path)) {
                @unlink($path);
            }
            $this->db->delete('backups', 'id = ?', [(int) $row['id']]);
            $removed++;
        }

        return $removed;
    }

    // -----------------------------------------------------------------------

    /**
     * @return array{success:bool,message:string,tables:int}
     */
    private function dumpWithMysqldump(string $path): array
    {
        if (!function_exists('proc_open')) {
            return ['success' => false, 'message' => 'proc_open is disabled on this host.', 'tables' => 0];
        }

        $binary = $this->locateMysqldump();
        if ($binary === null) {
            return ['success' => false, 'message' => 'mysqldump was not found.', 'tables' => 0];
        }

        // Credentials go through the environment, never the command line, so they
        // never appear in the process list.
        $command = sprintf(
            '%s --host=%s --port=%d --user=%s --single-transaction --quick --skip-lock-tables --routines --default-character-set=utf8mb4 %s',
            escapeshellcmd($binary),
            escapeshellarg((string) Config::get('db.host', 'localhost')),
            (int) Config::get('db.port', 3306),
            escapeshellarg((string) Config::get('db.user', '')),
            escapeshellarg((string) Config::get('db.name', ''))
        );

        $descriptors = [1 => ['file', $path, 'w'], 2 => ['pipe', 'w']];
        $process     = @proc_open(
            $command,
            $descriptors,
            $pipes,
            null,
            ['MYSQL_PWD' => (string) Config::get('db.pass', '')]
        );

        if (!is_resource($process)) {
            return ['success' => false, 'message' => 'mysqldump could not be started.', 'tables' => 0];
        }

        $stderr = stream_get_contents($pipes[2]) ?: '';
        fclose($pipes[2]);
        $exit = proc_close($process);

        if ($exit !== 0 || (int) (@filesize($path) ?: 0) < 100) {
            @unlink($path);

            return [
                'success' => false,
                'message' => 'mysqldump exited with code ' . $exit . ' ' . substr(trim($stderr), 0, 200),
                'tables'  => 0,
            ];
        }

        return ['success' => true, 'message' => 'Dumped with mysqldump.', 'tables' => $this->countTables()];
    }

    private function locateMysqldump(): ?string
    {
        foreach (['/usr/bin/mysqldump', '/usr/local/bin/mysqldump', '/usr/local/mysql/bin/mysqldump', '/opt/cpanel/mysql/bin/mysqldump'] as $candidate) {
            if (is_file($candidate) && is_executable($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * Portable dump: schema + data, written in batches so memory stays flat even
     * on large tables.
     *
     * @return array{success:bool,message:string,tables:int}
     */
    private function dumpWithPhp(string $path): array
    {
        $handle = @fopen($path, 'w');
        if ($handle === false) {
            return ['success' => false, 'message' => 'The backup file could not be opened for writing.', 'tables' => 0];
        }

        $pdo = $this->db->pdo();

        fwrite($handle, "-- HostFlow database backup\n");
        fwrite($handle, '-- Generated ' . gmdate('Y-m-d H:i:s') . " UTC\n");
        fwrite($handle, "-- Restore with: mysql -u USER -p DATABASE < this-file.sql\n\n");
        fwrite($handle, "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS = 0;\nSET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO';\n\n");

        $tables = $pdo->query('SHOW FULL TABLES WHERE Table_type = "BASE TABLE"')->fetchAll(PDO::FETCH_NUM);
        $count  = 0;

        foreach ($tables as $row) {
            $table = (string) $row[0];
            $count++;

            $create = $pdo->query('SHOW CREATE TABLE `' . str_replace('`', '', $table) . '`')->fetch(PDO::FETCH_NUM);
            fwrite($handle, "\n-- ----------------------------\n-- Table: " . $table . "\n-- ----------------------------\n");
            fwrite($handle, 'DROP TABLE IF EXISTS `' . $table . "`;\n");
            fwrite($handle, ((string) ($create[1] ?? '')) . ";\n\n");

            $offset = 0;
            $chunk  = 200;
            while (true) {
                $rows = $pdo->query(sprintf(
                    'SELECT * FROM `%s` LIMIT %d OFFSET %d',
                    str_replace('`', '', $table),
                    $chunk,
                    $offset
                ))->fetchAll(PDO::FETCH_ASSOC);

                if ($rows === []) {
                    break;
                }

                $columns = '`' . implode('`, `', array_keys($rows[0])) . '`';
                $values  = [];
                foreach ($rows as $record) {
                    $escaped = [];
                    foreach ($record as $value) {
                        if ($value === null) {
                            $escaped[] = 'NULL';
                        } elseif (is_int($value) || is_float($value)) {
                            $escaped[] = (string) $value;
                        } else {
                            $escaped[] = $pdo->quote((string) $value);
                        }
                    }
                    $values[] = '(' . implode(', ', $escaped) . ')';
                }

                fwrite($handle, sprintf(
                    "INSERT INTO `%s` (%s) VALUES\n%s;\n",
                    $table,
                    $columns,
                    implode(",\n", $values)
                ));

                $offset += $chunk;
            }
        }

        fwrite($handle, "\nSET FOREIGN_KEY_CHECKS = 1;\n");
        fclose($handle);

        return ['success' => true, 'message' => 'Dumped with the PHP fallback.', 'tables' => $count];
    }

    private function countTables(): int
    {
        return (int) $this->db->scalar(
            'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()'
        );
    }

    public function humanSize(int $bytes): string
    {
        if ($bytes >= 1073741824) {
            return number_format($bytes / 1073741824, 2) . ' GB';
        }
        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 2) . ' MB';
        }
        if ($bytes >= 1024) {
            return number_format($bytes / 1024, 1) . ' KB';
        }

        return $bytes . ' B';
    }

    /**
     * @return array{success:bool,message:string,backup_id:int,filename:string}
     */
    private function fail(string $message): array
    {
        return ['success' => false, 'message' => $message, 'backup_id' => 0, 'filename' => ''];
    }
}
