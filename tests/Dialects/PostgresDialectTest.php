<?php

declare(strict_types=1);

namespace SenLtd\CsvToSql\Tests\Dialects;

use PHPUnit\Framework\TestCase;
use SenLtd\CsvToSql\Dialects\PostgresDialect;

final class PostgresDialectTest extends TestCase
{
    public function testInsertPrefix(): void
    {
        $d = new PostgresDialect();
        $this->assertSame(
            'INSERT INTO "users" ("id", "name") VALUES ',
            $d->insertPrefix('users', ['"id"', '"name"'], 'insert'),
        );
    }

    public function testInsertIgnoreSuffixUsesOnConflictDoNothing(): void
    {
        $d = new PostgresDialect();
        $this->assertSame(' ON CONFLICT DO NOTHING', $d->insertSuffix(['"id"'], [], 'insert-ignore'));
    }

    public function testUpsertOnConflictExcluded(): void
    {
        $d = new PostgresDialect();
        $suffix = $d->insertSuffix(['"id"', '"name"'], ['"id"'], 'upsert');
        $this->assertStringContainsString('ON CONFLICT ("id")', $suffix);
        $this->assertStringContainsString('"name" = EXCLUDED."name"', $suffix);
        $this->assertStringNotContainsString('"id" = EXCLUDED."id"', $suffix);
    }

    public function testColumnTypes(): void
    {
        $d = new PostgresDialect();
        $this->assertSame('BIGINT', $d->columnType('int'));
        $this->assertSame('DOUBLE PRECISION', $d->columnType('real'));
        $this->assertSame('BOOLEAN', $d->columnType('bool'));
        $this->assertSame('TEXT', $d->columnType('text'));
    }
}
