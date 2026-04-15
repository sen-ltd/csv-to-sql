<?php

declare(strict_types=1);

namespace SenLtd\CsvToSql\Tests\Dialects;

use PHPUnit\Framework\TestCase;
use SenLtd\CsvToSql\Dialects\SqliteDialect;

final class SqliteDialectTest extends TestCase
{
    public function testInsertOrIgnorePrefix(): void
    {
        $d = new SqliteDialect();
        $this->assertStringStartsWith(
            'INSERT OR IGNORE INTO',
            $d->insertPrefix('users', ['"id"'], 'insert-ignore'),
        );
    }

    public function testUpsertUsesExcludedKeyword(): void
    {
        $d = new SqliteDialect();
        $suffix = $d->insertSuffix(['"id"', '"name"'], ['"id"'], 'upsert');
        $this->assertStringContainsString('ON CONFLICT ("id")', $suffix);
        $this->assertStringContainsString('"name" = excluded."name"', $suffix);
    }

    public function testBooleanLiteralIsIntegerStyle(): void
    {
        $d = new SqliteDialect();
        $this->assertSame('1', $d->boolLiteral(true));
        $this->assertSame('0', $d->boolLiteral(false));
    }

    public function testColumnTypes(): void
    {
        $d = new SqliteDialect();
        $this->assertSame('INTEGER', $d->columnType('int'));
        $this->assertSame('REAL', $d->columnType('real'));
        $this->assertSame('INTEGER', $d->columnType('bool'));
        $this->assertSame('TEXT', $d->columnType('text'));
    }
}
