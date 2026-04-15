<?php

declare(strict_types=1);

namespace SenLtd\CsvToSql;

use SenLtd\CsvToSql\Dialects\DialectInterface;

/**
 * The Emitter takes a dialect, schema info, and an iterable of rows and
 * produces SQL. It handles:
 *
 *   - plain INSERT / INSERT IGNORE / UPSERT with dialect-aware syntax
 *   - batched multi-row VALUES tuples (one statement every N rows)
 *   - prepared statements (returns SQL with ? placeholders + parameter rows)
 *   - CREATE TABLE IF NOT EXISTS header using inferred abstract types
 *
 * It never interpolates raw input into SQL — all values go through Escaper.
 */
final class Emitter
{
    public function __construct(
        private readonly DialectInterface $dialect,
        private readonly Escaper $escaper,
    ) {
    }

    /**
     * Build a CREATE TABLE statement from the inferred type map.
     *
     * @param list<string> $headers
     * @param array<string, string> $types
     */
    public function createTable(string $table, array $headers, array $types): string
    {
        $lines = [];
        foreach ($headers as $h) {
            $type = $types[$h] ?? 'text';
            $sqlType = $this->dialect->columnType($type === 'json' ? 'text' : $type);
            $lines[] = '  ' . $this->dialect->quoteIdent($h) . ' ' . $sqlType;
        }
        return sprintf(
            "CREATE TABLE IF NOT EXISTS %s (\n%s\n);\n",
            $this->dialect->quoteIdent($table),
            implode(",\n", $lines),
        );
    }

    /**
     * Coerce a raw CSV cell to a typed PHP value based on the column type.
     *
     * Returns null for NULL-equivalent cells, otherwise the typed value.
     */
    public function coerce(string $raw, string $type, string $nullLiteral): string|int|float|bool|null
    {
        if ($raw === $nullLiteral) {
            return null;
        }
        return match ($type) {
            'int' => (int) $raw,
            'real' => (float) $raw,
            'bool' => $this->coerceBool($raw),
            default => $raw, // text, json, or anything else: keep as string
        };
    }

    private function coerceBool(string $raw): bool
    {
        $norm = strtolower($raw);
        $truthy = ['true', 't', 'yes', 'y', '1'];
        $falsy = ['false', 'f', 'no', 'n', '0'];
        if (in_array($norm, $truthy, true)) {
            return true;
        }
        if (in_array($norm, $falsy, true)) {
            return false;
        }
        throw new \InvalidArgumentException("not a boolean: {$raw}");
    }

    /**
     * Emit INSERT (or variant) statements in batches.
     *
     * @param list<string> $headers
     * @param array<string, string> $types
     * @param iterable<list<string>> $rows
     * @param list<string> $keyColumns raw (unquoted) key column names
     * @param callable(string):void $write
     */
    public function emitInserts(
        string $table,
        array $headers,
        array $types,
        iterable $rows,
        int $batchSize,
        string $mode,
        array $keyColumns,
        string $nullLiteral,
        callable $write,
    ): int {
        if ($batchSize < 1) {
            throw new \InvalidArgumentException('batch size must be >= 1');
        }
        $quotedCols = array_map(fn (string $h): string => $this->dialect->quoteIdent($h), $headers);
        $quotedKeys = array_map(fn (string $k): string => $this->dialect->quoteIdent($k), $keyColumns);
        $prefix = $this->dialect->insertPrefix($table, $quotedCols, $mode);
        $suffix = $this->dialect->insertSuffix($quotedCols, $quotedKeys, $mode);

        $tuples = [];
        $rowCount = 0;
        foreach ($rows as $row) {
            $tuples[] = $this->buildTuple($headers, $types, $row, $nullLiteral);
            $rowCount++;
            if (count($tuples) >= $batchSize) {
                $write($prefix . implode(', ', $tuples) . $suffix . ";\n");
                $tuples = [];
            }
        }
        if ($tuples !== []) {
            $write($prefix . implode(', ', $tuples) . $suffix . ";\n");
        }
        return $rowCount;
    }

    /**
     * Build one "(v1, v2, v3)" tuple for a row.
     *
     * @param list<string> $headers
     * @param array<string, string> $types
     * @param list<string> $row
     */
    public function buildTuple(array $headers, array $types, array $row, string $nullLiteral): string
    {
        $parts = [];
        foreach ($headers as $i => $h) {
            $raw = $row[$i] ?? '';
            $typed = $this->coerce($raw, $types[$h] ?? 'text', $nullLiteral);
            $parts[] = $this->escaper->literal($typed);
        }
        return '(' . implode(', ', $parts) . ')';
    }

    /**
     * Emit a prepared-statement style INSERT (with ? placeholders) plus the
     * parameter array as JSON. This is the honest, production-grade path.
     *
     * @param list<string> $headers
     * @param array<string, string> $types
     * @param iterable<list<string>> $rows
     * @return array{sql: string, params: list<list<string|int|float|bool|null>>}
     */
    public function emitPrepared(
        string $table,
        array $headers,
        array $types,
        iterable $rows,
        string $nullLiteral,
    ): array {
        $quotedCols = array_map(fn (string $h): string => $this->dialect->quoteIdent($h), $headers);
        $placeholders = implode(', ', array_fill(0, count($headers), '?'));
        $sql = sprintf(
            '%s%s;',
            $this->dialect->insertPrefix($table, $quotedCols, 'insert'),
            '(' . $placeholders . ')',
        );
        $params = [];
        foreach ($rows as $row) {
            $r = [];
            foreach ($headers as $i => $h) {
                $raw = $row[$i] ?? '';
                $r[] = $this->coerce($raw, $types[$h] ?? 'text', $nullLiteral);
            }
            $params[] = $r;
        }
        return ['sql' => $sql, 'params' => $params];
    }
}
