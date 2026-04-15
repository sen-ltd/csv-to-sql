<?php

declare(strict_types=1);

namespace SenLtd\CsvToSql\Tests\Dialects;

use PHPUnit\Framework\TestCase;
use SenLtd\CsvToSql\Dialects\StandardDialect;

final class StandardDialectTest extends TestCase
{
    public function testInsertPrefix(): void
    {
        $d = new StandardDialect();
        $this->assertSame(
            'INSERT INTO "users" ("id") VALUES ',
            $d->insertPrefix('users', ['"id"'], 'insert'),
        );
    }

    public function testInsertIgnoreEmitsCommentAboveInsert(): void
    {
        $d = new StandardDialect();
        $out = $d->insertPrefix('users', ['"id"'], 'insert-ignore');
        $this->assertStringContainsString('-- insert-ignore', $out);
        $this->assertStringContainsString('INSERT INTO "users"', $out);
    }

    public function testUpsertEmitsCommentAboveInsert(): void
    {
        $d = new StandardDialect();
        $out = $d->insertPrefix('users', ['"id"'], 'upsert');
        $this->assertStringContainsString('-- upsert', $out);
    }

    public function testSuffixIsEmpty(): void
    {
        $d = new StandardDialect();
        $this->assertSame('', $d->insertSuffix(['"id"'], ['"id"'], 'upsert'));
    }
}
