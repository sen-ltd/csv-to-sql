<?php

declare(strict_types=1);

namespace SenLtd\CsvToSql\Tests;

use PHPUnit\Framework\TestCase;
use SenLtd\CsvToSql\Dialects\MySqlDialect;
use SenLtd\CsvToSql\Dialects\PostgresDialect;
use SenLtd\CsvToSql\Dialects\SqliteDialect;
use SenLtd\CsvToSql\Emitter;
use SenLtd\CsvToSql\Escaper;

final class EmitterTest extends TestCase
{
    private function mysql(): Emitter
    {
        $d = new MySqlDialect();
        return new Emitter($d, new Escaper($d));
    }

    private function pg(): Emitter
    {
        $d = new PostgresDialect();
        return new Emitter($d, new Escaper($d));
    }

    public function testSingleRowInsertMySql(): void
    {
        $e = $this->mysql();
        $headers = ['id', 'name', 'active'];
        $types = ['id' => 'int', 'name' => 'text', 'active' => 'bool'];
        $out = '';
        $e->emitInserts('users', $headers, $types, [['1', 'alice', 'true']], 10, 'insert', [], '', function (string $s) use (&$out) {
            $out .= $s;
        });
        $this->assertSame(
            "INSERT INTO `users` (`id`, `name`, `active`) VALUES (1, 'alice', TRUE);\n",
            $out,
        );
    }

    public function testBatchSizeThreeRowsThreeProducesOneStatement(): void
    {
        $e = $this->mysql();
        $headers = ['id', 'name', 'age', 'active'];
        $types = ['id' => 'int', 'name' => 'text', 'age' => 'int', 'active' => 'bool'];
        $rows = [
            ['1', 'alice', '30', 'true'],
            ['2', 'bob, jr', '25', 'false'],
            ['3', "carol's", '', 'true'],
        ];
        $out = '';
        $e->emitInserts('users', $headers, $types, $rows, 3, 'insert', [], '', function (string $s) use (&$out) {
            $out .= $s;
        });
        $this->assertStringContainsString("'carol''s'", $out);
        $this->assertStringContainsString('NULL', $out); // empty age becomes NULL for an int col
        $this->assertStringContainsString('TRUE', $out);
        $this->assertStringContainsString('FALSE', $out);
        // One statement → one terminating ;
        $this->assertSame(1, substr_count($out, ';'));
    }

    public function testBatchSizeTwoOverFiveRowsEmitsThreeStatements(): void
    {
        $e = $this->mysql();
        $headers = ['id'];
        $types = ['id' => 'int'];
        $rows = [['1'], ['2'], ['3'], ['4'], ['5']];
        $out = '';
        $e->emitInserts('t', $headers, $types, $rows, 2, 'insert', [], '', function (string $s) use (&$out) {
            $out .= $s;
        });
        $this->assertSame(3, substr_count($out, ';'));
    }

    public function testInsertIgnorePostgres(): void
    {
        $e = $this->pg();
        $headers = ['id'];
        $types = ['id' => 'int'];
        $out = '';
        $e->emitInserts('t', $headers, $types, [['1']], 10, 'insert-ignore', [], '', function (string $s) use (&$out) {
            $out .= $s;
        });
        $this->assertStringContainsString('ON CONFLICT DO NOTHING', $out);
    }

    public function testUpsertPostgresWithKey(): void
    {
        $e = $this->pg();
        $headers = ['id', 'name'];
        $types = ['id' => 'int', 'name' => 'text'];
        $out = '';
        $e->emitInserts('t', $headers, $types, [['1', 'alice']], 10, 'upsert', ['id'], '', function (string $s) use (&$out) {
            $out .= $s;
        });
        $this->assertStringContainsString('ON CONFLICT ("id") DO UPDATE SET "name" = EXCLUDED."name"', $out);
    }

    public function testSqliteUpsertUsesExcludedLowercase(): void
    {
        $d = new SqliteDialect();
        $e = new Emitter($d, new Escaper($d));
        $out = '';
        $e->emitInserts(
            't',
            ['id', 'name'],
            ['id' => 'int', 'name' => 'text'],
            [['1', 'alice']],
            10,
            'upsert',
            ['id'],
            '',
            function (string $s) use (&$out) { $out .= $s; },
        );
        $this->assertStringContainsString('excluded."name"', $out);
    }

    public function testPreparedModeReturnsPlaceholderSqlAndParams(): void
    {
        $e = $this->mysql();
        $result = $e->emitPrepared(
            'users',
            ['id', 'name'],
            ['id' => 'int', 'name' => 'text'],
            [['1', 'alice'], ['2', "bob's"]],
            '',
        );
        $this->assertSame('INSERT INTO `users` (`id`, `name`) VALUES (?, ?);', $result['sql']);
        $this->assertSame([[1, 'alice'], [2, "bob's"]], $result['params']);
    }

    public function testCreateTableUsesInferredTypes(): void
    {
        $e = $this->mysql();
        $sql = $e->createTable('users', ['id', 'name', 'active'], ['id' => 'int', 'name' => 'text', 'active' => 'bool']);
        $this->assertStringContainsString('CREATE TABLE IF NOT EXISTS `users`', $sql);
        $this->assertStringContainsString('`id` BIGINT', $sql);
        $this->assertStringContainsString('`name` TEXT', $sql);
        $this->assertStringContainsString('`active` TINYINT(1)', $sql);
    }

    public function testNullValueInheritsNullLiteralOverride(): void
    {
        $e = $this->mysql();
        $out = '';
        $e->emitInserts(
            't',
            ['n'],
            ['n' => 'int'],
            [['NULL'], ['42']],
            10,
            'insert',
            [],
            'NULL',
            function (string $s) use (&$out) { $out .= $s; },
        );
        $this->assertStringContainsString('(NULL)', $out);
        $this->assertStringContainsString('(42)', $out);
    }

    public function testBatchSizeZeroRejected(): void
    {
        $e = $this->mysql();
        $this->expectException(\InvalidArgumentException::class);
        $e->emitInserts('t', ['id'], ['id' => 'int'], [['1']], 0, 'insert', [], '', fn ($_) => null);
    }

    public function testCoerceBoolAcceptsCommonTokens(): void
    {
        $e = $this->mysql();
        $this->assertTrue($e->coerce('true', 'bool', ''));
        $this->assertTrue($e->coerce('YES', 'bool', ''));
        $this->assertFalse($e->coerce('f', 'bool', ''));
        $this->assertSame(null, $e->coerce('', 'bool', ''));
    }

    public function testCarolsEscapedAcrossAllDialects(): void
    {
        foreach ([new MySqlDialect(), new PostgresDialect(), new SqliteDialect()] as $d) {
            $e = new Emitter($d, new Escaper($d));
            $out = '';
            $e->emitInserts(
                't',
                ['name'],
                ['name' => 'text'],
                [["carol's"]],
                1,
                'insert',
                [],
                '',
                function (string $s) use (&$out) { $out .= $s; },
            );
            $this->assertStringContainsString("'carol''s'", $out, "dialect {$d->name()} broke carol's escape");
            $this->assertStringNotContainsString("\\'", $out, "dialect {$d->name()} used backslash escape");
        }
    }
}
