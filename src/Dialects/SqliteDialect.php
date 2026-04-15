<?php

declare(strict_types=1);

namespace SenLtd\CsvToSql\Dialects;

final class SqliteDialect implements DialectInterface
{
    public function name(): string
    {
        return 'sqlite';
    }

    public function quoteIdent(string $name): string
    {
        return '"' . str_replace('"', '""', $name) . '"';
    }

    public function boolLiteral(bool $value): string
    {
        // SQLite has no native boolean; 1/0 is the conventional literal.
        return $value ? '1' : '0';
    }

    public function insertPrefix(string $table, array $columns, string $mode): string
    {
        $verb = match ($mode) {
            'insert-ignore' => 'INSERT OR IGNORE INTO',
            'upsert' => 'INSERT INTO',
            default => 'INSERT INTO',
        };
        return sprintf('%s %s (%s) VALUES ', $verb, $this->quoteIdent($table), implode(', ', $columns));
    }

    public function insertSuffix(array $columns, array $keyColumns, string $mode): string
    {
        if ($mode !== 'upsert') {
            return '';
        }
        $keySet = array_flip($keyColumns);
        $updates = [];
        foreach ($columns as $c) {
            if (isset($keySet[$c])) {
                continue;
            }
            $updates[] = sprintf('%s = excluded.%s', $c, $c);
        }
        $keys = implode(', ', $keyColumns);
        if ($updates === []) {
            return ' ON CONFLICT (' . $keys . ') DO NOTHING';
        }
        return ' ON CONFLICT (' . $keys . ') DO UPDATE SET ' . implode(', ', $updates);
    }

    public function columnType(string $abstractType): string
    {
        return match ($abstractType) {
            'int' => 'INTEGER',
            'real' => 'REAL',
            'bool' => 'INTEGER',
            default => 'TEXT',
        };
    }
}
