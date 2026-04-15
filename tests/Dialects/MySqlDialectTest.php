<?php

declare(strict_types=1);

namespace SenLtd\CsvToSql\Tests\Dialects;

use PHPUnit\Framework\TestCase;
use SenLtd\CsvToSql\Dialects\MySqlDialect;

final class MySqlDialectTest extends TestCase
{
    public function testInsertPrefix(): void
    {
        $d = new MySqlDialect();
        $this->assertSame(
            'INSERT INTO `users` (`id`, `name`) VALUES ',
            $d->insertPrefix('users', ['`id`', '`name`'], 'insert'),
        );
    }

    public function testInsertIgnorePrefix(): void
    {
        $d = new MySqlDialect();
        $this->assertStringStartsWith('INSERT IGNORE INTO', $d->insertPrefix('users', ['`id`'], 'insert-ignore'));
    }

    public function testUpsertSuffixExcludesKeyColumns(): void
    {
        $d = new MySqlDialect();
        $suffix = $d->insertSuffix(['`id`', '`name`', '`age`'], ['`id`'], 'upsert');
        $this->assertStringContainsString('ON DUPLICATE KEY UPDATE', $suffix);
        $this->assertStringContainsString('`name` = VALUES(`name`)', $suffix);
        $this->assertStringContainsString('`age` = VALUES(`age`)', $suffix);
        $this->assertStringNotContainsString('`id` = VALUES(`id`)', $suffix);
    }

    public function testColumnTypes(): void
    {
        $d = new MySqlDialect();
        $this->assertSame('BIGINT', $d->columnType('int'));
        $this->assertSame('DOUBLE', $d->columnType('real'));
        $this->assertSame('TINYINT(1)', $d->columnType('bool'));
        $this->assertSame('TEXT', $d->columnType('text'));
    }
}
