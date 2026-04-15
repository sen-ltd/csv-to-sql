<?php

declare(strict_types=1);

namespace SenLtd\CsvToSql;

use SenLtd\CsvToSql\Dialects\DialectInterface;
use SenLtd\CsvToSql\Dialects\MySqlDialect;
use SenLtd\CsvToSql\Dialects\PostgresDialect;
use SenLtd\CsvToSql\Dialects\SqliteDialect;
use SenLtd\CsvToSql\Dialects\StandardDialect;

/**
 * CLI entrypoint. Pure-ish: takes argv + stream callbacks, returns exit code.
 *
 * Exit codes:
 *   0  success
 *   1  file error (missing / unreadable CSV)
 *   2  bad args
 */
final class Cli
{
    public const EXIT_OK = 0;
    public const EXIT_IO = 1;
    public const EXIT_BAD = 2;

    public const VERSION = '0.1.0';

    /**
     * @param list<string> $argv  argv WITHOUT the program name
     * @param callable(string):void $stdout
     * @param callable(string):void $stderr
     */
    public function run(array $argv, callable $stdout, callable $stderr): int
    {
        $opts = $this->parseArgs($argv);
        if (is_int($opts)) {
            if ($opts === self::EXIT_BAD) {
                $stderr("bad arguments — try --help\n");
            }
            return $opts;
        }

        if ($opts['help']) {
            $stdout($this->helpText());
            return self::EXIT_OK;
        }
        if ($opts['version']) {
            $stdout('csv-to-sql ' . self::VERSION . "\n");
            return self::EXIT_OK;
        }

        if ($opts['file'] === null || $opts['table'] === null) {
            $stderr("usage: csv-to-sql <file.csv> <table-name> [flags]\n");
            return self::EXIT_BAD;
        }

        $path = $opts['file'];
        if (!is_file($path) || !is_readable($path)) {
            $stderr("file not found or unreadable: {$path}\n");
            return self::EXIT_IO;
        }

        $dialect = $this->dialectFor($opts['dialect']);
        $escaper = new Escaper($dialect);
        $emitter = new Emitter($dialect, $escaper);
        $inferrer = new TypeInferrer();

        $handle = fopen($path, 'rb');
        if ($handle === false) {
            $stderr("cannot open: {$path}\n");
            return self::EXIT_IO;
        }

        try {
            $reader = new CsvReader($handle);
            try {
                $headers = $reader->header();
            } catch (\RuntimeException $e) {
                $stderr($e->getMessage() . "\n");
                return self::EXIT_IO;
            }
            if ($headers === []) {
                $stderr("no columns in header row\n");
                return self::EXIT_IO;
            }
            $reader->skip($opts['skip']);

            // Slurp all rows once. For huge files the caller should set a
            // large batch and accept the memory cost; --mode prepared also
            // buffers fully because it emits a params array.
            $allRows = [];
            foreach ($reader->rows() as $row) {
                // Pad short rows to header width so tuple building is safe.
                while (count($row) < count($headers)) {
                    $row[] = $opts['null'];
                }
                $allRows[] = $row;
            }
        } finally {
            fclose($handle);
        }

        try {
            $overrides = TypeInferrer::parseTypeMap($opts['typeMap']);
        } catch (\InvalidArgumentException $e) {
            $stderr($e->getMessage() . "\n");
            return self::EXIT_BAD;
        }

        if ($opts['noInfer']) {
            $types = [];
            foreach ($headers as $h) {
                $types[$h] = 'text';
            }
        } else {
            $sample = array_slice($allRows, 0, TypeInferrer::SAMPLE_SIZE);
            $types = $inferrer->infer($headers, $sample, $opts['null']);
        }
        $types = $inferrer->applyOverrides($types, $overrides);

        if ($opts['includeCreate']) {
            $stdout($emitter->createTable($opts['table'], $headers, $types));
        }

        try {
            if ($opts['mode'] === 'prepared') {
                $result = $emitter->emitPrepared($opts['table'], $headers, $types, $allRows, $opts['null']);
                $stdout("-- prepared statement SQL (use parameter array for values):\n");
                $stdout($result['sql'] . "\n");
                $json = json_encode($result['params'], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
                if ($opts['paramsOut'] !== null) {
                    $ok = file_put_contents($opts['paramsOut'], $json === false ? '[]' : $json);
                    if ($ok === false) {
                        $stderr("cannot write params file: {$opts['paramsOut']}\n");
                        return self::EXIT_IO;
                    }
                    $stdout("-- parameter rows written to: {$opts['paramsOut']}\n");
                } else {
                    $stdout("-- parameter rows (JSON):\n");
                    $stdout(($json === false ? '[]' : $json) . "\n");
                }
                return self::EXIT_OK;
            }

            if ($opts['mode'] === 'upsert' && $opts['keyColumns'] === []) {
                $stderr("--mode upsert requires --key COL\n");
                return self::EXIT_BAD;
            }

            $emitter->emitInserts(
                table: $opts['table'],
                headers: $headers,
                types: $types,
                rows: $allRows,
                batchSize: $opts['batch'],
                mode: $opts['mode'],
                keyColumns: $opts['keyColumns'],
                nullLiteral: $opts['null'],
                write: $stdout,
            );
        } catch (\InvalidArgumentException $e) {
            $stderr($e->getMessage() . "\n");
            return self::EXIT_BAD;
        }

        return self::EXIT_OK;
    }

    /**
     * @param list<string> $argv
     * @return array{file:?string,table:?string,dialect:string,mode:string,batch:int,skip:int,null:string,typeMap:string,noInfer:bool,includeCreate:bool,keyColumns:list<string>,paramsOut:?string,help:bool,version:bool}|int
     */
    public function parseArgs(array $argv)
    {
        $file = null;
        $table = null;
        $dialect = 'mysql';
        $mode = 'insert';
        $batch = 100;
        $skip = 0;
        $null = '';
        $typeMap = '';
        $noInfer = false;
        $includeCreate = false;
        $keyColumns = [];
        $paramsOut = null;
        $help = false;
        $version = false;
        $positional = [];

        $take = static function (array $argv, int &$i): ?string {
            $i++;
            return $argv[$i] ?? null;
        };

        $n = count($argv);
        for ($i = 0; $i < $n; $i++) {
            $a = $argv[$i];
            switch ($a) {
                case '-h':
                case '--help':
                    $help = true;
                    break;
                case '-V':
                case '--version':
                    $version = true;
                    break;
                case '--dialect':
                    $v = $take($argv, $i);
                    if ($v === null || !in_array($v, ['mysql', 'postgres', 'sqlite', 'standard'], true)) {
                        return self::EXIT_BAD;
                    }
                    $dialect = $v;
                    break;
                case '--mode':
                    $v = $take($argv, $i);
                    if ($v === null || !in_array($v, ['insert', 'insert-ignore', 'upsert', 'prepared'], true)) {
                        return self::EXIT_BAD;
                    }
                    $mode = $v;
                    break;
                case '--batch':
                    $v = $take($argv, $i);
                    if ($v === null || !ctype_digit($v) || (int) $v < 1) {
                        return self::EXIT_BAD;
                    }
                    $batch = (int) $v;
                    break;
                case '--skip-rows':
                    $v = $take($argv, $i);
                    if ($v === null || !ctype_digit($v)) {
                        return self::EXIT_BAD;
                    }
                    $skip = (int) $v;
                    break;
                case '--null-value':
                    $v = $take($argv, $i);
                    if ($v === null) {
                        return self::EXIT_BAD;
                    }
                    $null = $v;
                    break;
                case '--type-map':
                    $v = $take($argv, $i);
                    if ($v === null) {
                        return self::EXIT_BAD;
                    }
                    $typeMap = $v;
                    break;
                case '--no-type-inference':
                    $noInfer = true;
                    break;
                case '--include-create':
                    $includeCreate = true;
                    break;
                case '--key':
                    $v = $take($argv, $i);
                    if ($v === null || $v === '') {
                        return self::EXIT_BAD;
                    }
                    foreach (explode(',', $v) as $k) {
                        $k = trim($k);
                        if ($k !== '') {
                            $keyColumns[] = $k;
                        }
                    }
                    break;
                case '--params-out':
                    $v = $take($argv, $i);
                    if ($v === null || $v === '') {
                        return self::EXIT_BAD;
                    }
                    $paramsOut = $v;
                    break;
                default:
                    if (str_starts_with($a, '--') || (strlen($a) > 1 && $a[0] === '-')) {
                        return self::EXIT_BAD;
                    }
                    $positional[] = $a;
            }
        }

        if (count($positional) >= 1) {
            $file = $positional[0];
        }
        if (count($positional) >= 2) {
            $table = $positional[1];
        }
        if (count($positional) > 2) {
            return self::EXIT_BAD;
        }

        return [
            'file' => $file,
            'table' => $table,
            'dialect' => $dialect,
            'mode' => $mode,
            'batch' => $batch,
            'skip' => $skip,
            'null' => $null,
            'typeMap' => $typeMap,
            'noInfer' => $noInfer,
            'includeCreate' => $includeCreate,
            'keyColumns' => $keyColumns,
            'paramsOut' => $paramsOut,
            'help' => $help,
            'version' => $version,
        ];
    }

    public function dialectFor(string $name): DialectInterface
    {
        return match ($name) {
            'mysql' => new MySqlDialect(),
            'postgres' => new PostgresDialect(),
            'sqlite' => new SqliteDialect(),
            'standard' => new StandardDialect(),
            default => throw new \InvalidArgumentException("unknown dialect: {$name}"),
        };
    }

    private function helpText(): string
    {
        return <<<HELP
csv-to-sql — turn CSV files into dialect-aware SQL INSERT statements

Usage:
  csv-to-sql <file.csv> <table-name> [options]

Options:
  --dialect NAME         mysql (default) | postgres | sqlite | standard
  --mode NAME            insert (default) | insert-ignore | upsert | prepared
  --key COL[,COL]        conflict column(s) for upsert mode
  --batch N              rows per multi-row INSERT (default 100)
  --skip-rows N          skip N data rows after the header
  --null-value STR       CSV cell literal to treat as NULL (default "")
  --type-map LIST        override inferred types: col1:int,col2:bool,col3:text
  --no-type-inference    treat every column as text
  --include-create       prepend CREATE TABLE IF NOT EXISTS using inferred types
  --params-out FILE      (prepared mode) write parameter rows to FILE instead of stdout
  -h, --help             print this help
  -V, --version          print version

Exit codes:
  0  success
  1  file error
  2  bad args

Examples:
  csv-to-sql users.csv users --dialect postgres --batch 500
  csv-to-sql users.csv users --mode upsert --key id
  csv-to-sql users.csv users --mode prepared --params-out params.json
  csv-to-sql users.csv users --include-create --type-map zip:text,phone:text

HELP;
    }
}
