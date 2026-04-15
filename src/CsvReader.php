<?php

declare(strict_types=1);

namespace SenLtd\CsvToSql;

/**
 * Thin wrapper around fgetcsv that yields a header row and then each data
 * row as a list<string>. The reader is a generator so large files stream.
 */
final class CsvReader
{
    /**
     * @param resource $handle
     */
    public function __construct(
        private readonly mixed $handle,
        private readonly string $delimiter = ',',
        private readonly string $enclosure = '"',
        private readonly string $escape = '"', // "" style; PHP fgetcsv requires one char
    ) {
        if (!is_resource($this->handle)) {
            throw new \InvalidArgumentException('CsvReader expects an open resource');
        }
    }

    /**
     * Read the header row as a list of column names.
     *
     * @return list<string>
     */
    public function header(): array
    {
        $row = fgetcsv($this->handle, 0, $this->delimiter, $this->enclosure, $this->escape);
        if ($row === false || $row === [null]) {
            throw new \RuntimeException('empty CSV: no header row');
        }
        $out = [];
        foreach ($row as $cell) {
            $out[] = (string) ($cell ?? '');
        }
        return $out;
    }

    /**
     * Skip N data rows after the header. Useful when the header is followed
     * by decorative separator rows (export from certain tools).
     */
    public function skip(int $n): void
    {
        for ($i = 0; $i < $n; $i++) {
            $row = fgetcsv($this->handle, 0, $this->delimiter, $this->enclosure, $this->escape);
            if ($row === false) {
                return;
            }
        }
    }

    /**
     * Yield data rows as list<string>. Empty lines are skipped.
     *
     * @return \Generator<int, list<string>, void, void>
     */
    public function rows(): \Generator
    {
        $i = 0;
        while (($row = fgetcsv($this->handle, 0, $this->delimiter, $this->enclosure, $this->escape)) !== false) {
            if ($row === [null]) {
                // Blank line: PHP returns [null].
                continue;
            }
            $out = [];
            foreach ($row as $cell) {
                $out[] = (string) ($cell ?? '');
            }
            yield $i++ => $out;
        }
    }
}
