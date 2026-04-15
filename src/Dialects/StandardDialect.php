<?php

declare(strict_types=1);

namespace SenLtd\CsvToSql\Dialects;

/**
 * A conservative SQL:2008-ish dialect. Uses double-quoted identifiers,
 * single-quoted string literals with '' escaping, TRUE/FALSE booleans, and
 * emits a comment for insert-ignore / upsert since the core standard does
 * not define them. Fine for dumping data into any compliant engine.
 */
final class StandardDialect implements DialectInterface
{
    public function name(): string
    {
        return 'standard';
    }

    public function quoteIdent(string $name): string
    {
        return '"' . str_replace('"', '""', $name) . '"';
    }

    public function boolLiteral(bool $value): string
    {
        return $value ? 'TRUE' : 'FALSE';
    }

    public function insertPrefix(string $table, array $columns, string $mode): string
    {
        $prefix = sprintf('INSERT INTO %s (%s) VALUES ', $this->quoteIdent($table), implode(', ', $columns));
        if ($mode === 'insert-ignore') {
            return "-- insert-ignore: standard SQL has no ON CONFLICT; use a dialect flag\n" . $prefix;
        }
        if ($mode === 'upsert') {
            return "-- upsert: standard SQL MERGE omitted; use a dialect flag for production\n" . $prefix;
        }
        return $prefix;
    }

    public function insertSuffix(array $columns, array $keyColumns, string $mode): string
    {
        return '';
    }

    public function columnType(string $abstractType): string
    {
        return match ($abstractType) {
            'int' => 'BIGINT',
            'real' => 'DOUBLE PRECISION',
            'bool' => 'BOOLEAN',
            default => 'VARCHAR(1024)',
        };
    }
}
