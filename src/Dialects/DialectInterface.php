<?php

declare(strict_types=1);

namespace SenLtd\CsvToSql\Dialects;

/**
 * A SQL dialect knows how to quote identifiers, produce INSERT variants, and
 * express CREATE TABLE with native column types. Pure: no I/O, no state.
 */
interface DialectInterface
{
    public function name(): string;

    /**
     * Quote a table or column identifier using the dialect's preferred
     * identifier quote character.
     */
    public function quoteIdent(string $name): string;

    /**
     * Literal for a boolean value. MySQL uses TRUE/FALSE keywords which are
     * aliases for 1/0; Postgres and standard use TRUE/FALSE. SQLite has no
     * native boolean but accepts 1/0.
     */
    public function boolLiteral(bool $value): string;

    /**
     * Open the INSERT statement for the current mode.
     *
     * @param list<string> $columns already quoted
     * @return string text up to (and including) the " VALUES " keyword
     */
    public function insertPrefix(string $table, array $columns, string $mode): string;

    /**
     * Suffix appended after all VALUES tuples, before the terminating ;
     *
     * @param list<string> $columns already quoted
     * @param list<string> $keyColumns already quoted (for upsert)
     */
    public function insertSuffix(array $columns, array $keyColumns, string $mode): string;

    /**
     * Map an abstract type (int, real, bool, text) to the dialect's column
     * declaration for CREATE TABLE.
     */
    public function columnType(string $abstractType): string;
}
