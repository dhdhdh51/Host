<?php

declare(strict_types=1);

namespace App\Services;

use PDO;
use RuntimeException;

/**
 * Executes a .sql file statement by statement.
 *
 * A naive explode(';') breaks on semicolons inside string literals, so this
 * splitter tracks quoting state and strips line comments. Used by the installer
 * and by the upgrade routine.
 */
final class SqlRunner
{
    /**
     * @return int number of statements executed
     * @throws RuntimeException with the failing statement's position
     */
    public static function runFile(PDO $pdo, string $file): int
    {
        if (!is_file($file)) {
            throw new RuntimeException('SQL file not found: ' . basename($file));
        }
        $sql = file_get_contents($file);
        if ($sql === false) {
            throw new RuntimeException('SQL file could not be read: ' . basename($file));
        }

        return self::runSql($pdo, $sql);
    }

    public static function runSql(PDO $pdo, string $sql): int
    {
        $count = 0;
        foreach (self::split($sql) as $index => $statement) {
            $statement = trim($statement);
            if ($statement === '') {
                continue;
            }
            try {
                $pdo->exec($statement);
                $count++;
            } catch (\PDOException $e) {
                throw new RuntimeException(
                    sprintf('SQL statement %d failed: %s', $index + 1, $e->getMessage()),
                    0,
                    $e
                );
            }
        }

        return $count;
    }

    /**
     * @return list<string>
     */
    public static function split(string $sql): array
    {
        $statements = [];
        $current    = '';
        $length     = strlen($sql);
        $inSingle   = false;
        $inDouble   = false;
        $inBacktick = false;

        for ($i = 0; $i < $length; $i++) {
            $char = $sql[$i];
            $next = $i + 1 < $length ? $sql[$i + 1] : '';

            // Line comments only count outside string literals.
            if (!$inSingle && !$inDouble && !$inBacktick) {
                if (($char === '-' && $next === '-') || $char === '#') {
                    $eol = strpos($sql, "\n", $i);
                    $i   = $eol === false ? $length : $eol;
                    continue;
                }
                if ($char === '/' && $next === '*') {
                    $end = strpos($sql, '*/', $i + 2);
                    $i   = $end === false ? $length : $end + 1;
                    continue;
                }
            }

            if ($char === '\\' && ($inSingle || $inDouble)) {
                // Escaped character: copy both bytes verbatim.
                $current .= $char . $next;
                $i++;
                continue;
            }

            if ($char === "'" && !$inDouble && !$inBacktick) {
                $inSingle = !$inSingle;
            } elseif ($char === '"' && !$inSingle && !$inBacktick) {
                $inDouble = !$inDouble;
            } elseif ($char === '`' && !$inSingle && !$inDouble) {
                $inBacktick = !$inBacktick;
            }

            if ($char === ';' && !$inSingle && !$inDouble && !$inBacktick) {
                $statements[] = $current;
                $current      = '';
                continue;
            }

            $current .= $char;
        }

        if (trim($current) !== '') {
            $statements[] = $current;
        }

        return $statements;
    }
}
