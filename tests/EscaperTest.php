<?php

declare(strict_types=1);

namespace SenLtd\CsvToSql\Tests;

use PHPUnit\Framework\TestCase;
use SenLtd\CsvToSql\Dialects\MySqlDialect;
use SenLtd\CsvToSql\Dialects\PostgresDialect;
use SenLtd\CsvToSql\Dialects\SqliteDialect;
use SenLtd\CsvToSql\Dialects\StandardDialect;
use SenLtd\CsvToSql\Escaper;

final class EscaperTest extends TestCase
{
    public function testSingleQuoteIsDoubledNotBackslashEscaped(): void
    {
        $e = new Escaper(new MySqlDialect());
        // The carol's case — the whole article hangs on this.
        $this->assertSame("'carol''s'", $e->literal("carol's"));
        // Crucially we do NOT emit \'.
        $this->assertStringNotContainsString('\\', $e->literal("carol's"));
    }

    public function testBackslashIsLeftAlone(): void
    {
        // Because we don't use \ as an escape, a raw backslash passes through.
        // This is safe under NO_BACKSLASH_ESCAPES and equivalent everywhere.
        $e = new Escaper(new MySqlDialect());
        $this->assertSame("'a\\b'", $e->literal('a\\b'));
    }

    public function testNewlineAndTabInString(): void
    {
        $e = new Escaper(new PostgresDialect());
        $this->assertSame("'line1\nline2'", $e->literal("line1\nline2"));
        $this->assertSame("'a\tb'", $e->literal("a\tb"));
    }

    public function testNullByteRejected(): void
    {
        $e = new Escaper(new MySqlDialect());
        $this->expectException(\InvalidArgumentException::class);
        $e->literal("a\0b");
    }

    public function testNullValue(): void
    {
        $e = new Escaper(new SqliteDialect());
        $this->assertSame('NULL', $e->literal(null));
    }

    public function testBooleanMySql(): void
    {
        $e = new Escaper(new MySqlDialect());
        $this->assertSame('TRUE', $e->literal(true));
        $this->assertSame('FALSE', $e->literal(false));
    }

    public function testBooleanSqliteIsIntegerLiteral(): void
    {
        $e = new Escaper(new SqliteDialect());
        $this->assertSame('1', $e->literal(true));
        $this->assertSame('0', $e->literal(false));
    }

    public function testIntegerLiteral(): void
    {
        $e = new Escaper(new MySqlDialect());
        $this->assertSame('42', $e->literal(42));
        $this->assertSame('-7', $e->literal(-7));
    }

    public function testFloatLiteral(): void
    {
        $e = new Escaper(new PostgresDialect());
        $this->assertSame('3.14', $e->literal(3.14));
    }

    public function testNonFiniteFloatRejected(): void
    {
        $e = new Escaper(new PostgresDialect());
        $this->expectException(\InvalidArgumentException::class);
        $e->literal(NAN);
    }

    public function testAllDialectsAgreeOnQuoteDoubling(): void
    {
        // Every dialect uses '' for string escaping — that's the whole point.
        foreach ([new MySqlDialect(), new PostgresDialect(), new SqliteDialect(), new StandardDialect()] as $d) {
            $e = new Escaper($d);
            $this->assertSame("'it''s'", $e->literal("it's"), "dialect {$d->name()} broke '' escaping");
        }
    }

    public function testIdentQuotingPerDialect(): void
    {
        $this->assertSame('`users`', (new Escaper(new MySqlDialect()))->ident('users'));
        $this->assertSame('"users"', (new Escaper(new PostgresDialect()))->ident('users'));
        $this->assertSame('"users"', (new Escaper(new SqliteDialect()))->ident('users'));
        $this->assertSame('"users"', (new Escaper(new StandardDialect()))->ident('users'));
    }

    public function testIdentWithEmbeddedQuoteChar(): void
    {
        $this->assertSame('`we``ird`', (new Escaper(new MySqlDialect()))->ident('we`ird'));
        $this->assertSame('"we""ird"', (new Escaper(new PostgresDialect()))->ident('we"ird'));
    }
}
