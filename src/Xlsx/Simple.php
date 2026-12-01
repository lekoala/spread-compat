<?php

declare(strict_types=1);

namespace LeKoala\SpreadCompat\Xlsx;

use Generator;
use RuntimeException;
use Shuchkin\SimpleXLSX;
use Shuchkin\SimpleXLSXGen;
use LeKoala\SpreadCompat\Xlsx\XlsxAdapter;

/**
 * This class allows you to read and write csv easily if you
 * don't have League or OpenSpout installed
 */
class Simple extends XlsxAdapter
{
    /**
     * @param string $filename
     * @param mixed ...$opts
     * @return Generator<mixed>
     */
    public function readFile(
        string $filename,
        ...$opts
    ): Generator {
        $this->configure(...$opts);

        /** @var SimpleXLSX|null $xlsx */
        $xlsx = SimpleXLSX::parse($filename);
        if (!$xlsx) {
            $err = SimpleXLSX::parseError();
            if (!is_string($err)) {
                $err = "unknown error";
            }
            throw new RuntimeException("Parse error: $err");
        }
        $headers = null;

        /** @var iterable<array<array<string, mixed>>> $rows */
        $rows = $xlsx->readRowsEx();
        foreach ($rows as $cells) {
            $r = [];
            foreach ($cells as $cell) {
                $value = $cell['value'] ?? '';
                $formatValue = $cell['format'] ?? '';
                $format = is_string($formatValue) ? strtolower(str_replace('\\', '', $formatValue)) : '';
                if (($cell['type'] ?? '') === 'n' && is_string($value)) {
                    if (
                        preg_match('/^\[(h|hh|m|mm|s|ss)]/i', $format)
                        && preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $value)
                    ) {
                        // SimpleXLSX formats duration serials on the Excel epoch.
                        // Convert the displayed timestamp back to elapsed seconds.
                        $timestamp = strtotime($value . ' UTC');
                        if ($timestamp !== false) {
                            // SimpleXLSX does not offset fractional serials below
                            // one day to the 1899 Excel epoch.
                            $elapsed = str_starts_with($value, '1970-01-01 ')
                                ? $timestamp
                                : $timestamp + 2_209_161_600;
                            $hours = intdiv($elapsed, 3600);
                            $minutes = intdiv($elapsed % 3600, 60);
                            $seconds = $elapsed % 60;
                            $value = \LeKoala\Baresheet\Spread::formatDurationComponents(
                                false,
                                $hours,
                                $minutes,
                                $seconds
                            );
                        }
                    } elseif (
                        !str_contains($format, 'y') && !str_contains($format, 'd')
                        && preg_match('/(\d{2}:\d{2}:\d{2})$/', $value, $matches)
                    ) {
                        $value = $matches[1];
                    } elseif (preg_match('/^(\d{4}-\d{2}-\d{2}) 00:00:00$/', $value, $matches)) {
                        $value = $matches[1];
                    }
                }
                $r[] = $value;
            }
            $r = $this->canonicalizeRow($r);
            $empty = !array_filter(
                $r,
                static fn ($value) => $value !== null && $value !== ''
            );
            if ($empty) {
                continue;
            }
            if ($this->assoc) {
                if ($headers === null) {
                    $headers = $r;
                    continue;
                }
                $r = array_combine($headers, $r);
            }
            yield $r;
        }
    }

    protected function getWriter(iterable $data): SimpleXLSXGen
    {
        if (!is_array($data)) {
            $data = iterator_to_array($data);
        }

        /** @var SimpleXLSXGen|null $xlsx */
        $xlsx = SimpleXLSXGen::fromArray($data);
        if (!$xlsx) {
            throw new RuntimeException("Read from array error");
        }
        if ($this->creator) {
            $xlsx->setAuthor($this->creator);
        }
        if ($this->autofilter) {
            $xlsx->autoFilter($this->autofilter);
        }
        if ($this->freezePane) {
            $xlsx->freezePanes($this->freezePane);
        }
        return $xlsx;
    }

    /**
     * @param iterable<array<float|int|string|\Stringable|null>> $data
     * @param string $filename
     * @param mixed ...$opts
     * @return bool
     */
    public function writeFile(
        iterable $data,
        string $filename,
        ...$opts
    ): bool {
        $this->configure(...$opts);
        $xlsx = $this->getWriter($data);
        $xlsx->saveAs($filename);
        return true;
    }

    /**
     * @param iterable<array<float|int|string|\Stringable|null>> $data
     * @param string $filename
     * @param mixed ...$opts
     * @return void
     */
    public function output(
        iterable $data,
        string $filename,
        ...$opts
    ): void {
        $this->configure(...$opts);
        $xlsx = $this->getWriter($data);
        $xlsx->downloadAs($filename);
    }
}
