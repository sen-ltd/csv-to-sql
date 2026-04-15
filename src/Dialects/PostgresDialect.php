<?php

declare(strict_types=1);

namespace SenLtd\CsvToSql\Dialects;

final class PostgresDialect implements DialectInterface
{
    public function name(): string
    {
        return 'postgres';
    }

    public function quoteIdent(string $name): string
    {
        // SQL standard: double-quoted identifiers, escape " by doubling.
        return '"' . str_replace('"', '""', $name) . '"';
    }

    public function boolLiteral(bool $value): string
    {
        return $value ? 'TRUE' : 'FALSE';
    }

    public function insertPrefix(string $table, array $columns, string $mode): string
    {
        return sprintf('INSERT INTO %s (%s) VALUES ', $this->quoteIdent($table), implode(', ', $columns));
    }

    public function insertSuffix(array $columns, array $keyColumns, string $mode): string
    {
        if ($mode === 'insert-ignore') {
            return ' ON CONFLICT DO NOTHING';
        }
        if ($mode !== 'upsert') {
            return '';
        }
        $keySet = array_flip($keyColumns);
        $updates = [];
        foreach ($columns as $c) {
            if (isset($keySet[$c])) {
                continue;
            }
            $updates[] = sprintf('%s = EXCLUDED.%s', $c, $c);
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
            'int' => 'BIGINT',
            'real' => 'DOUBLE PRECISION',
            'bool' => 'BOOLEAN',
            default => 'TEXT',
        };
    }
}
