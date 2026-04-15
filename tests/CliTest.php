<?php

declare(strict_types=1);

namespace SenLtd\CsvToSql\Tests;

use PHPUnit\Framework\TestCase;
use SenLtd\CsvToSql\Cli;

final class CliTest extends TestCase
{
    private string $tmpDir;

    protected function setUp(): void
    {
        $this->tmpDir = sys_get_temp_dir() . '/csv-to-sql-test-' . bin2hex(random_bytes(4));
        mkdir($this->tmpDir, 0o755, true);
    }

    protected function tearDown(): void
    {
        if (!is_dir($this->tmpDir)) {
            return;
        }
        foreach (scandir($this->tmpDir) ?: [] as $f) {
            if ($f === '.' || $f === '..') {
                continue;
            }
            @unlink($this->tmpDir . '/' . $f);
        }
        @rmdir($this->tmpDir);
    }

    private function writeCsv(string $name, string $content): string
    {
        $path = $this->tmpDir . '/' . $name;
        file_put_contents($path, $content);
        return $path;
    }

    /**
     * @return array{int, string, string}
     */
    private function runCli(array $argv): array
    {
        $cli = new Cli();
        $out = '';
        $err = '';
        $exit = $cli->run(
            $argv,
            function (string $s) use (&$out) { $out .= $s; },
            function (string $s) use (&$err) { $err .= $s; },
        );
        return [$exit, $out, $err];
    }

    public function testHelp(): void
    {
        [$exit, $out, $_] = $this->runCli(['--help']);
        $this->assertSame(0, $exit);
        $this->assertStringContainsString('csv-to-sql', $out);
        $this->assertStringContainsString('Usage', $out);
    }

    public function testVersion(): void
    {
        [$exit, $out, $_] = $this->runCli(['--version']);
        $this->assertSame(0, $exit);
        $this->assertStringContainsString('csv-to-sql', $out);
    }

    public function testMissingFile(): void
    {
        [$exit, $_, $err] = $this->runCli(['/no/such/file.csv', 'users']);
        $this->assertSame(Cli::EXIT_IO, $exit);
        $this->assertStringContainsString('not found', $err);
    }

    public function testBadDialectReturnsBadArgs(): void
    {
        [$exit] = $this->runCli(['--dialect', 'oracle', 'x.csv', 'users']);
        $this->assertSame(Cli::EXIT_BAD, $exit);
    }

    public function testCarolSingleQuoteRoundTripMySql(): void
    {
        $csv = $this->writeCsv('u.csv', "id,name,age,active\n1,alice,30,true\n2,\"bob, jr\",25,false\n3,carol's,,true\n");
        [$exit, $out, $err] = $this->runCli([$csv, 'users', '--dialect', 'mysql', '--batch', '3']);
        $this->assertSame(0, $exit, "stderr: {$err}");
        $this->assertStringContainsString("'carol''s'", $out);
        $this->assertStringContainsString("'bob, jr'", $out);
        $this->assertStringContainsString('TRUE', $out);
        $this->assertStringContainsString('NULL', $out); // empty age → NULL
        $this->assertStringStartsWith('INSERT INTO `users`', $out);
    }

    public function testUpsertRequiresKey(): void
    {
        $csv = $this->writeCsv('u.csv', "id,name\n1,alice\n");
        [$exit, $_, $err] = $this->runCli([$csv, 'users', '--mode', 'upsert']);
        $this->assertSame(Cli::EXIT_BAD, $exit);
        $this->assertStringContainsString('requires --key', $err);
    }

    public function testPostgresUpsertOnConflictSyntax(): void
    {
        $csv = $this->writeCsv('u.csv', "id,name\n1,alice\n");
        [$exit, $out] = $this->runCli([$csv, 'users', '--dialect', 'postgres', '--mode', 'upsert', '--key', 'id']);
        $this->assertSame(0, $exit);
        $this->assertStringContainsString('ON CONFLICT ("id") DO UPDATE SET "name" = EXCLUDED."name"', $out);
    }

    public function testPreparedModeEmitsPlaceholderAndJson(): void
    {
        $csv = $this->writeCsv('u.csv', "id,name\n1,alice\n2,bob\n");
        [$exit, $out] = $this->runCli([$csv, 'users', '--mode', 'prepared']);
        $this->assertSame(0, $exit);
        $this->assertStringContainsString('(?, ?)', $out);
        // JSON array of parameter rows follows.
        $this->assertMatchesRegularExpression('/\[\s*\[\s*1,/', $out);
    }

    public function testIncludeCreatePrependsCreateTable(): void
    {
        $csv = $this->writeCsv('u.csv', "id,name\n1,alice\n");
        [$exit, $out] = $this->runCli([$csv, 'users', '--include-create']);
        $this->assertSame(0, $exit);
        $this->assertStringStartsWith('CREATE TABLE IF NOT EXISTS', $out);
        $this->assertStringContainsString('INSERT INTO', $out);
    }

    public function testTypeMapOverridePreservesZipAsText(): void
    {
        $csv = $this->writeCsv('u.csv', "id,zip\n1,90210\n2,94107\n");
        // Without override, zip would be int. Override forces text.
        [$exit, $out] = $this->runCli([$csv, 'users', '--type-map', 'zip:text', '--include-create']);
        $this->assertSame(0, $exit);
        $this->assertStringContainsString("'90210'", $out);
        $this->assertStringContainsString('`zip` TEXT', $out);
    }

    public function testLeadingZeroNotInferredAsInt(): void
    {
        $csv = $this->writeCsv('u.csv', "id,phone\n1,0123456789\n2,0987654321\n");
        [$exit, $out] = $this->runCli([$csv, 'users']);
        $this->assertSame(0, $exit);
        $this->assertStringContainsString("'0123456789'", $out);
    }

    public function testNullValueOverride(): void
    {
        $csv = $this->writeCsv('u.csv', "id,maybe\n1,NA\n2,42\n");
        [$exit, $out] = $this->runCli([$csv, 'users', '--null-value', 'NA']);
        $this->assertSame(0, $exit);
        $this->assertStringContainsString('NULL', $out);
    }

    public function testStandardDialectEmitsComment(): void
    {
        $csv = $this->writeCsv('u.csv', "id\n1\n");
        [$exit, $out] = $this->runCli([$csv, 'users', '--dialect', 'standard', '--mode', 'insert-ignore']);
        $this->assertSame(0, $exit);
        $this->assertStringContainsString('-- insert-ignore', $out);
    }
}
