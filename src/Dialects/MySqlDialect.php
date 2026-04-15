<?php

declare(strict_types=1);

namespace SenLtd\CsvToSql\Dialects;

final class MySqlDialect implements DialectInterface
{
    public function name(): string
    {
        return 'mysql';
    }

    public function quoteIdent(string $name): string
    {
        // Backtick is the MySQL identifier quote. Escape backticks by doubling.
        return '`' . str_replace('`', '``', $name) . '`';
    }

    public function boolLiteral(bool $value): string
    {
        return $value ? 'TRUE' : 'FALSE';
    }

    public function insertPrefix(string $table, array $columns, string $mode): string
    {
        $verb = match ($mode) {
            'insert-ignore' => 'INSERT IGNORE INTO',
            default => 'INSERT INTO',
        };
        return sprintf('%s %s (%s) VALUES ', $verb, $this->quoteIdent($table), implode(', ', $columns));
    }

    public function insertSuffix(array $columns, array $keyColumns, string $mode): string
    {
        if ($mode !== 'upsert') {
            return '';
        }
        // ON DUPLICATE KEY UPDATE col = VALUES(col), ... for non-key columns.
        $keySet = array_flip($keyColumns);
        $updates = [];
        foreach ($columns as $c) {
            if (isset($keySet[$c])) {
                continue;
            }
            $updates[] = sprintf('%s = VALUES(%s)', $c, $c);
        }
        if ($updates === []) {
            // All columns are key columns → nothing to update; emit a no-op.
            return ' ON DUPLICATE KEY UPDATE ' . $columns[0] . ' = ' . $columns[0];
        }
        return ' ON DUPLICATE KEY UPDATE ' . implode(', ', $updates);
    }

    public function columnType(string $abstractType): string
    {
        return match ($abstractType) {
            'int' => 'BIGINT',
            'real' => 'DOUBLE',
            'bool' => 'TINYINT(1)',
            default => 'TEXT',
        };
    }
}
