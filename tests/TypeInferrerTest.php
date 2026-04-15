<?php

declare(strict_types=1);

namespace SenLtd\CsvToSql\Tests;

use PHPUnit\Framework\TestCase;
use SenLtd\CsvToSql\TypeInferrer;

final class TypeInferrerTest extends TestCase
{
    public function testAllIntegers(): void
    {
        $i = new TypeInferrer();
        $types = $i->infer(['age'], [['1'], ['2'], ['30']]);
        $this->assertSame(['age' => 'int'], $types);
    }

    public function testMixedIntAndFloatYieldsReal(): void
    {
        $i = new TypeInferrer();
        $types = $i->infer(['score'], [['1'], ['2.5'], ['3']]);
        $this->assertSame(['score' => 'real'], $types);
    }

    public function testAllBooleanTokens(): void
    {
        $i = new TypeInferrer();
        $types = $i->infer(['active'], [['true'], ['false'], ['true']]);
        $this->assertSame(['active' => 'bool'], $types);
    }

    public function testMixedTextFallsBackToText(): void
    {
        $i = new TypeInferrer();
        $types = $i->infer(['x'], [['1'], ['abc'], ['3']]);
        $this->assertSame(['x' => 'text'], $types);
    }

    public function testLeadingZeroKeptAsText(): void
    {
        // Phone numbers, ZIP codes — the real-world gotcha.
        $i = new TypeInferrer();
        $types = $i->infer(['zip'], [['01234'], ['02111'], ['90210']]);
        $this->assertSame(['zip' => 'text'], $types);
    }

    public function testAllNullColumnDefaultsToText(): void
    {
        $i = new TypeInferrer();
        $types = $i->infer(['maybe'], [[''], [''], ['']]);
        $this->assertSame(['maybe' => 'text'], $types);
    }

    public function testNullCellsIgnoredWhenJudging(): void
    {
        $i = new TypeInferrer();
        $types = $i->infer(['n'], [['1'], [''], ['2']]);
        $this->assertSame(['n' => 'int'], $types);
    }

    public function testCustomNullLiteral(): void
    {
        $i = new TypeInferrer();
        $types = $i->infer(['n'], [['1'], ['NULL'], ['2']], 'NULL');
        $this->assertSame(['n' => 'int'], $types);
    }

    public function testParseTypeMap(): void
    {
        $map = TypeInferrer::parseTypeMap('zip:text,active:bool,score:real');
        $this->assertSame(['zip' => 'text', 'active' => 'bool', 'score' => 'real'], $map);
    }

    public function testParseTypeMapRejectsUnknownType(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        TypeInferrer::parseTypeMap('zip:banana');
    }

    public function testParseTypeMapAliases(): void
    {
        $map = TypeInferrer::parseTypeMap('a:float,b:boolean,c:string');
        $this->assertSame(['a' => 'real', 'b' => 'bool', 'c' => 'text'], $map);
    }

    public function testApplyOverrides(): void
    {
        $i = new TypeInferrer();
        $inferred = ['zip' => 'int', 'name' => 'text'];
        $this->assertSame(
            ['zip' => 'text', 'name' => 'text'],
            $i->applyOverrides($inferred, ['zip' => 'text']),
        );
    }

    public function testLooksLikeIntRejectsLeadingZero(): void
    {
        $i = new TypeInferrer();
        $this->assertFalse($i->looksLikeInt('007'));
        $this->assertTrue($i->looksLikeInt('0')); // standalone zero is OK
        $this->assertTrue($i->looksLikeInt('42'));
        $this->assertTrue($i->looksLikeInt('-7'));
    }
}
