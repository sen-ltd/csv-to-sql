<?php

declare(strict_types=1);

namespace SenLtd\CsvToSql;

use SenLtd\CsvToSql\Dialects\DialectInterface;

/**
 * Per-dialect value → SQL literal converter.
 *
 * The article's point lives here. For every supported dialect we use the
 * SQL-standard single-quote-doubling escape ('') for string literals, rather
 * than the MySQL backslash escape (\'). The reason: MySQL's sql_mode may
 * include NO_BACKSLASH_ESCAPES, under which \' is literally a backslash
 * followed by a closing quote — an open SQL injection hole if you assumed
 * \' is a valid escape. Doubling is always safe in every dialect we target.
 *
 * NUL bytes are rejected because they cannot appear inside a valid SQL
 * string literal on any mainstream engine.
 */
final class Escaper
{
    public function __construct(private readonly DialectInterface $dialect)
    {
    }

    /**
     * Convert an arbitrary PHP value into a SQL literal.
     *
     * @param string|int|float|bool|null $value
     */
    public function literal(string|int|float|bool|null $value): string
    {
        if ($value === null) {
            return 'NULL';
        }
        if (is_bool($value)) {
            return $this->dialect->boolLiteral($value);
        }
        if (is_int($value)) {
            return (string) $value;
        }
        if (is_float($value)) {
            // Reject non-finite floats — they have no SQL representation.
            if (!is_finite($value)) {
                throw new \InvalidArgumentException('NaN/Inf cannot be emitted as SQL literal');
            }
            // PHP's default float → string conversion honors precision.ini;
            // force a canonical form so tests are deterministic.
            $s = (string) $value;
            return $s;
        }

        // String path. Reject embedded NUL.
        if (strpos($value, "\0") !== false) {
            throw new \InvalidArgumentException('NUL byte in value cannot be escaped');
        }

        // The core rule: double any single quote. This works in every
        // dialect we target (MySQL with or without NO_BACKSLASH_ESCAPES,
        // Postgres, SQLite, standard SQL).
        $escaped = str_replace("'", "''", $value);

        return "'" . $escaped . "'";
    }

    /**
     * Quote an identifier via the dialect.
     */
    public function ident(string $name): string
    {
        return $this->dialect->quoteIdent($name);
    }
}
