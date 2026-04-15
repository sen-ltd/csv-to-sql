<?php

declare(strict_types=1);

namespace SenLtd\CsvToSql\Tests;

use PHPUnit\Framework\TestCase;
use SenLtd\CsvToSql\CsvReader;

final class CsvReaderTest extends TestCase
{
    /**
     * @return resource
     */
    private function mem(string $content)
    {
        $h = fopen('php://memory', 'r+');
        $this->assertNotFalse($h);
        fwrite($h, $content);
        rewind($h);
        return $h;
    }

    public function testReadHeader(): void
    {
        $r = new CsvReader($this->mem("a,b,c\n1,2,3\n"));
        $this->assertSame(['a', 'b', 'c'], $r->header());
    }

    public function testIterateRows(): void
    {
        $r = new CsvReader($this->mem("a,b\n1,2\n3,4\n"));
        $r->header();
        $rows = iterator_to_array($r->rows(), false);
        $this->assertSame([['1', '2'], ['3', '4']], $rows);
    }

    public function testQuotedFieldsAndEmbeddedComma(): void
    {
        $r = new CsvReader($this->mem("a,b\n\"bob, jr\",42\n"));
        $r->header();
        $rows = iterator_to_array($r->rows(), false);
        $this->assertSame([['bob, jr', '42']], $rows);
    }

    public function testEmbeddedQuoteInQuotedField(): void
    {
        // CSV standard: doubled "" inside a quoted field represents a single ".
        $r = new CsvReader($this->mem("a\n\"she said \"\"hi\"\"\"\n"));
        $r->header();
        $rows = iterator_to_array($r->rows(), false);
        $this->assertSame([['she said "hi"']], $rows);
    }

    public function testSkipRows(): void
    {
        $r = new CsvReader($this->mem("a,b\n---,---\n1,2\n"));
        $r->header();
        $r->skip(1);
        $rows = iterator_to_array($r->rows(), false);
        $this->assertSame([['1', '2']], $rows);
    }

    public function testEmptyFileRaises(): void
    {
        $r = new CsvReader($this->mem(''));
        $this->expectException(\RuntimeException::class);
        $r->header();
    }
}
