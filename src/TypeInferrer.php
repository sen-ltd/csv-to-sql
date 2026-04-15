<?php

declare(strict_types=1);

namespace SenLtd\CsvToSql;

/**
 * Per-column type inference. Given the first N rows of data, decide the
 * abstract type for each column. Rules:
 *
 *   - Skip NULL-equivalent values when judging a column.
 *   - If every non-null value in a column parses as int → 'int'.
 *   - Else if every non-null value parses as int OR float → 'real'.
 *   - Else if every non-null value is a recognized boolean token → 'bool'.
 *   - Else → 'text'.
 *   - A column that is 100% NULL → 'text' (safe default).
 *
 * Critically, values with a leading zero (like "007" or a ZIP code "01234")
 * are NOT inferred as int — they must survive the round-trip as strings.
 * This is one of the two real-world gotchas documented in the article.
 */
final class TypeInferrer
{
    public const SAMPLE_SIZE = 100;

    /** @var array<string, int> */
    private const BOOL_TOKENS = [
        'true' => 1, 'false' => 0,
        't' => 1, 'f' => 0,
        'yes' => 1, 'no' => 0,
        'y' => 1, 'n' => 0,
    ];

    /**
     * @param list<string> $headers
     * @param list<list<string>> $sampleRows
     * @param string $nullLiteral the CSV cell value treated as NULL
     * @return array<string, string> column name → abstract type
     */
    public function infer(array $headers, array $sampleRows, string $nullLiteral = ''): array
    {
        $result = [];
        foreach ($headers as $colIdx => $col) {
            $result[$col] = $this->inferColumn($sampleRows, $colIdx, $nullLiteral);
        }
        return $result;
    }

    /**
     * @param list<list<string>> $rows
     */
    private function inferColumn(array $rows, int $colIdx, string $nullLiteral): string
    {
        $allInt = true;
        $allNumeric = true;
        $allBool = true;
        $seenAnyValue = false;

        foreach ($rows as $row) {
            if (!isset($row[$colIdx])) {
                continue;
            }
            $raw = $row[$colIdx];
            if ($raw === $nullLiteral) {
                continue;
            }
            $seenAnyValue = true;

            if (!$this->looksLikeInt($raw)) {
                $allInt = false;
            }
            if (!$this->looksLikeNumeric($raw)) {
                $allNumeric = false;
            }
            if (!isset(self::BOOL_TOKENS[strtolower($raw)])) {
                $allBool = false;
            }

            if (!$allInt && !$allNumeric && !$allBool) {
                break; // early exit: must be text
            }
        }

        if (!$seenAnyValue) {
            return 'text';
        }
        if ($allBool) {
            return 'bool';
        }
        if ($allInt) {
            return 'int';
        }
        if ($allNumeric) {
            return 'real';
        }
        return 'text';
    }

    public function looksLikeInt(string $s): bool
    {
        if ($s === '' || $s === '-' || $s === '+') {
            return false;
        }
        // Strip optional leading sign.
        $body = ($s[0] === '-' || $s[0] === '+') ? substr($s, 1) : $s;
        if ($body === '' || !ctype_digit($body)) {
            return false;
        }
        // Leading zero? Keep as text to preserve phone numbers / ZIPs.
        if (strlen($body) > 1 && $body[0] === '0') {
            return false;
        }
        return true;
    }

    public function looksLikeNumeric(string $s): bool
    {
        if ($s === '') {
            return false;
        }
        // We accept int, float, scientific, but not thousands separators.
        if (!preg_match('/^[+-]?(\d+\.\d*|\.\d+|\d+)([eE][+-]?\d+)?$/', $s)) {
            return false;
        }
        // Same leading-zero guard for the integer part.
        $sign = ($s[0] === '-' || $s[0] === '+') ? 1 : 0;
        $intPart = substr($s, $sign);
        $dot = strpos($intPart, '.');
        if ($dot === false) {
            $intPart = preg_replace('/[eE].*$/', '', $intPart);
        } else {
            $intPart = substr($intPart, 0, $dot);
        }
        if ($intPart !== '' && strlen($intPart) > 1 && $intPart[0] === '0') {
            return false;
        }
        return true;
    }

    /**
     * @param array<string, string> $overrides column → type
     * @param array<string, string> $inferred
     * @return array<string, string>
     */
    public function applyOverrides(array $inferred, array $overrides): array
    {
        foreach ($overrides as $col => $type) {
            $inferred[$col] = $type;
        }
        return $inferred;
    }

    /**
     * @return array<string, string>
     */
    public static function parseTypeMap(string $spec): array
    {
        $out = [];
        if ($spec === '') {
            return $out;
        }
        foreach (explode(',', $spec) as $pair) {
            $pair = trim($pair);
            if ($pair === '') {
                continue;
            }
            if (!str_contains($pair, ':')) {
                throw new \InvalidArgumentException("invalid --type-map entry: {$pair}");
            }
            [$col, $type] = explode(':', $pair, 2);
            $col = trim($col);
            $type = strtolower(trim($type));
            if (!in_array($type, ['int', 'real', 'float', 'bool', 'boolean', 'text', 'string', 'json'], true)) {
                throw new \InvalidArgumentException("unknown type in --type-map: {$type}");
            }
            // Normalize.
            $type = match ($type) {
                'float' => 'real',
                'boolean' => 'bool',
                'string' => 'text',
                default => $type,
            };
            $out[$col] = $type;
        }
        return $out;
    }
}
