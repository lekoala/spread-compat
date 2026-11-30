<?php

declare(strict_types=1);

namespace LeKoala\SpreadCompat;

use Exception;
use Generator;
use LeKoala\SpreadCompat\Common\Options;
use LeKoala\SpreadCompat\Common\ZipUtils;
use RuntimeException;
use ZipArchive;
use BadMethodCallException;

/**
 * This class provides a static facade for adapters
 */
class SpreadCompat
{
    // Adapters names
    public const PHP_SPREADSHEET = "PhpSpreadsheet";
    public const OPEN_SPOUT = "OpenSpout";
    public const LEAGUE = "League";
    public const SIMPLE = "Simple";
    public const NATIVE = "Native";
    public const BARESHEET = "Baresheet";
    public const XLSWRITER = "Xlswriter";

    public const EXT_XLS = "xls";
    public const EXT_XLSX = "xlsx";
    public const EXT_CSV = "csv";
    public const EXT_ODS = "ods";

    public static ?string $preferredCsvAdapter = null;
    public static ?string $preferredXlsxAdapter = null;
    /**
     * @deprecated Typo, use $preferredXlsxAdapter instead. Will be removed in a future version.
     */
    public static ?string $preferredXslxAdapter = null;
    public static ?string $preferredOdsAdapter = null;

    public static function getAdapterName(string $ext): string
    {
        if (!$ext) {
            throw new Exception("The file has no extension and no extension parameter is set");
        }

        $ext = strtolower($ext);
        $adapter = match ($ext) {
            self::EXT_XLS => self::getXlsAdapter(),
            self::EXT_CSV => self::getCsvAdapter(),
            self::EXT_XLSX => self::getXlsxAdapter(),
            self::EXT_ODS => self::getOdsAdapter(),
            default => null,
        };

        if ($adapter === null) {
            throw new Exception("No adapter found for $ext");
        }

        return $adapter;
    }

    /**
     * Legacy xls is only supported by PhpSpreadsheet
     */
    private static function getXlsAdapter(): ?string
    {
        if (class_exists(\PhpOffice\PhpSpreadsheet\Worksheet\Row::class)) {
            return self::PHP_SPREADSHEET;
        }
        return null;
    }

    /**
     * Check that the adapter class exists for the given format and that the
     * dependency behind it is actually available, so we never fall back to an
     * adapter that cannot work.
     */
    private static function isAdapterAvailable(string $ext, string $name): bool
    {
        if (!class_exists(self::getAdapterClass($ext, $name))) {
            return false;
        }

        return match ($name) {
            self::BARESHEET, self::NATIVE => class_exists(\LeKoala\Baresheet\Spread::class),
            self::XLSWRITER => extension_loaded('xlswriter'),
            self::LEAGUE => class_exists(\League\Csv\Reader::class),
            self::OPEN_SPOUT => class_exists(\OpenSpout\Common\Entity\Row::class),
            self::PHP_SPREADSHEET => class_exists(\PhpOffice\PhpSpreadsheet\Worksheet\Row::class),
            self::SIMPLE => class_exists(\Shuchkin\SimpleXLSX::class),
            default => false,
        };
    }

    private static function getCsvAdapter(): string
    {
        if (
            self::$preferredCsvAdapter !== null &&
            self::isAdapterAvailable(self::EXT_CSV, self::$preferredCsvAdapter)
        ) {
            return self::$preferredCsvAdapter;
        }

        return self::BARESHEET;
    }

    private static function getXlsxAdapter(): string
    {
        $preferred = self::$preferredXlsxAdapter ?? self::$preferredXslxAdapter;

        if ($preferred !== null && self::isAdapterAvailable(self::EXT_XLSX, $preferred)) {
            return $preferred;
        }

        return self::BARESHEET;
    }

    private static function getOdsAdapter(): string
    {
        if (
            self::$preferredOdsAdapter !== null &&
            self::isAdapterAvailable(self::EXT_ODS, self::$preferredOdsAdapter)
        ) {
            return self::$preferredOdsAdapter;
        }

        return self::BARESHEET;
    }

    /**
     * Build the adapter class name for a given extension and adapter name.
     * Purely mechanical: no availability logic, that lives in isAdapterAvailable().
     */
    private static function getAdapterClass(string $ext, string $name): string
    {
        return '\\LeKoala\\SpreadCompat\\' . ucfirst(strtolower($ext)) . '\\' . $name;
    }

    public static function getAdapter(string $ext): SpreadInterface
    {
        $name = self::getAdapterName($ext);
        $class = self::getAdapterClass($ext, $name);
        if (!class_exists($class)) {
            throw new Exception("Invalid adapter $class");
        }
        return new ($class);
    }

    public static function getAdapterByName(string $ext, string $name): SpreadInterface
    {
        $class = self::getAdapterClass($ext, $name);
        if (!class_exists($class)) {
            throw new Exception("Invalid adapter $class");
        }
        if (!self::isAdapterAvailable($ext, $name)) {
            throw new Exception(sprintf('Adapter %s is not available for %s', $name, strtolower($ext)));
        }
        return new ($class);
    }

    public static function getAdapterForFile(string $filename, ?string $ext = null): SpreadInterface
    {
        if ($ext === null) {
            $ext = pathinfo($filename, PATHINFO_EXTENSION);
        }
        return self::getAdapter($ext);
    }

    /**
     * @param array<int,array<string,string>>|array<string,string> $opts
     * @param ?string $ext
     * @return ?SpreadInterface
     */
    public static function getAdapterFromOpts(array $opts, ?string $ext = null): ?SpreadInterface
    {
        $options = Options::normalize($opts);
        $name = $options['adapter'] ?? null;
        if ($name === null || !is_string($name)) {
            return null;
        }
        // It's a full class name
        if (is_a($name, SpreadInterface::class, true)) {
            return new ($name);
        }
        if (!$ext) {
            $ext = self::getExtensionFromOpts($opts);
        }
        // It's a partial name, we need the extension for this
        if ($ext) {
            return self::getAdapterByName($ext, $name);
        }
        return null;
    }

    /**
     * @return string
     */
    public static function getTempFilename(): string
    {
        $tmpDir = sys_get_temp_dir();
        $attempts = 0;
        $maxAttempts = 10;
        while ($attempts < $maxAttempts) {
            $random = bin2hex(random_bytes(16));
            $filename = $tmpDir . DIRECTORY_SEPARATOR . 'S_C' . $random . '.tmp';
            $handle = @fopen($filename, 'x');
            if ($handle !== false) {
                fclose($handle);
                chmod($filename, 0600);
                return $filename;
            }
            $attempts++;
        }
        throw new Exception("Unable to create a unique temporary file after $maxAttempts attempts");
    }

    public static function stringToTempFile(string $data): string
    {
        $filename = self::getTempFilename();
        file_put_contents($filename, $data);
        return $filename;
    }

    public static function isTempFile(string $file): bool
    {
        return str_starts_with(basename($file), 'S_C');
    }

    /**
     * Try to determine based on contents
     * Expect csv to be all printable chars
     *
     * Delegates to Baresheet, which distinguishes csv, xlsx and ods by inspecting
     * the raw bytes (zip-based formats are told apart by their mimetype marker).
     */
    public static function getExtensionForContent(string $contents): string
    {
        return \LeKoala\Baresheet\Spread::getExtensionForContent($contents);
    }

    /**
     * Don't forget fclose afterwards if you don't need the stream anymore
     *
     * @param resource $stream
     */
    public static function getStreamContents($stream): string
    {
        // Rewind to 0 before getting content from the start
        rewind($stream);
        $contents = stream_get_contents($stream);
        if ($contents === false) {
            $contents = "";
        }
        return $contents;
    }

    /**
     * The memory limit of php://temp can be controlled by appending /maxmemory:NN,
     * where NN is the maximum amount of data to keep in memory before using a temporary file, in bytes.
     *
     * @return resource
     */
    public static function getMaxMemTempStream()
    {
        $mb = 4;
        // Open for reading and writing; place the file pointer at the beginning of the file.
        $stream = fopen('php://temp/maxmemory:' . ($mb * 1024 * 1024), 'r+');
        if (!$stream) {
            throw new RuntimeException("Failed to open stream");
        }
        return $stream;
    }

    /**
     * @return resource
     */
    public static function getOutputStream(string $filename = 'php://output')
    {
        // Open for writing only; place the file pointer at the beginning of the file
        // and truncate the file to zero length. If the file does not exist, attempt to create it.
        $stream = @fopen($filename, 'w');
        if (!$stream) {
            throw new RuntimeException("Failed to open stream");
        }
        return $stream;
    }

    /**
     * @return resource
     */
    public static function getInputStream(string $filename)
    {
        // Open for reading only; place the file pointer at the beginning of the file.
        $stream = @fopen($filename, 'r');
        if (!$stream) {
            throw new RuntimeException("Failed to open stream");
        }
        return $stream;
    }

    public static function ensureExtension(string $filename, string $ext): string
    {
        $fileExt = pathinfo($filename, PATHINFO_EXTENSION);
        $ext = ltrim($ext, '.');
        if (strtolower($fileExt) !== strtolower($ext)) {
            $filename .= ".$ext";
        }
        return $filename;
    }

    public static function outputHeaders(string $contentType, string $filename): void
    {
        if (headers_sent()) {
            throw new RuntimeException("Headers already sent");
        }

        header('Content-Type: ' . $contentType);
        header(
            'Content-Disposition: attachment; ' .
                'filename="' . rawurlencode($filename) . '"; ' .
                'filename*=UTF-8\'\'' . rawurlencode($filename)
        );
        header('Cache-Control: max-age=0');
        header('Pragma: public');
    }

    /**
     * @param string $lower
     * @param string $upper
     * @return Generator<string>
     */
    public static function excelColumnRange(string $lower = 'A', string $upper = 'ZZ'): Generator
    {
        $start = self::columnLettersToIndex($lower);
        $end = self::columnLettersToIndex($upper);
        for ($index = $start; $index <= $end; $index++) {
            yield self::getLetter($index);
        }
    }

    private static function columnLettersToIndex(string $letters): int
    {
        $index = 0;
        foreach (str_split(strtoupper($letters)) as $char) {
            $index = $index * 26 + ord($char) - ord('A') + 1;
        }
        return $index;
    }

    /**
     * Convert date for the 1900 system
     * @link https://docs.sheetjs.com/docs/csf/features/dates/#1904-and-1900-date-systems
     * @link https://gist.github.com/benjibee/3e6189e6114bc591128f1d8f5f7c9edd
     * @link https://github.com/PHPOffice/PhpSpreadsheet/blob/master/src/PhpSpreadsheet/Shared/Date.php#L197-L234
     */
    public static function excelTimeToDate(float|string $value, ?string $format = null): string
    {
        if (!is_numeric($value)) {
            // Return non-numeric values as is, or throw an exception, or return an error string
            // Depending on desired behavior. Let's return as is for now.
            return $value;
        }

        $floatValue = is_string($value) ? floatval($value) : $value;
        $value = (string) $value;

        // Determine output format if not provided
        if ($format === null) {
            if ($floatValue < 1 && $floatValue > 0) {
                $format = 'H:i:s';
            } else {
                $format = str_contains($value, '.') ? 'Y-m-d H:i:s' : 'Y-m-d';
            }
        }

        // Base date calculation: Excel day 1 is 1900-01-01, but day 0 is effectively 1899-12-31.
        // Excel incorrectly treats 1900 as a leap year, so day 60 is Feb 29, 1900 (wrong).
        // Dates BEFORE day 60 need a base of 1899-12-31, dates AFTER need 1899-12-30 to compensate.
        $baseDate = $floatValue < 60 && $floatValue > 0 ? '1899-12-31' : '1899-12-30';

        $days = (int) floor($floatValue);

        $partDay = fmod($floatValue, 1);

        if ($days >= 0) {
            $days = '+' . $days;
        }
        $interval = "$days days";

        $dt = new \DateTime($baseDate);
        $dt->modify($interval);

        if ($partDay > 0) {
            // Calculate total seconds in the day part, rounding to the nearest second
            // to handle floating point inaccuracies like 53099.9999...
            $totalSeconds = (int) round($partDay * 86400);

            $hours = intdiv($totalSeconds, 3600);
            $totalSeconds %= 3600; // Get remainder seconds after extracting hours
            $minutes = intdiv($totalSeconds, 60);
            $seconds = $totalSeconds % 60;

            $dt->setTime($hours, $minutes, $seconds);
        }

        // For dates in the past, we need even more adjustements
        // But it would be much better to store these dates in TEXT
        if ($days < 0) {
            // Check if the date is before the Gregorian calendar adoption date
            // This is a bit arbitray and heavily context dependent but it works on our test file
            if ($dt->getTimestamp() <= strtotime('1582-10-15')) {
                $year = (int) $dt->format('Y');
                $diff = floor($year / 100) - floor($year / 400) - 2;
                if ($diff > 0) {
                    $dt->modify("- $diff days");
                }
            }
        }

        return $dt->format($format);
    }

    /**
     * Read properties from an excel file
     * @param string $filename
     * @return array{title:string,subject:string,creator:string,description:string,language:string,lastModifiedBy:string,keywords:string,category:string,revision:string}
     */
    public static function excelProperties(string $filename)
    {
        $zip = new ZipArchive();
        $zip->open($filename);

        $arr = [
            'title' => '',
            'subject' => '',
            'creator' => '',
            'description' => '',
            'language' => '',
            'lastModifiedBy' => '',
            'keywords' => '',
            'category' => '',
            'revision' => '',
        ];
        $props = ZipUtils::getData($zip, 'docProps/core.xml');
        if (!$props) {
            return $arr;
        }
        $matches = [];
        preg_match_all("/<(dc|cp):(\w+)>(.*?)<\/\\1:\\2>/", $props, $matches);
        $combine = array_combine($matches[2], $matches[3]);
        if ($combine) {
            $arr = array_merge($arr, $combine);
        }

        $zip->close();
        //@phpstan-ignore-next-line
        return $arr;
    }

    /**
     * String from column index.
     *
     * @param int $index Column index (1 = A)
     */
    public static function getLetter(int $index): string
    {
        /** @var array<int, string> $cache */
        static $cache = [];
        if (isset($cache[$index])) {
            return $cache[$index];
        }

        $n = $index - 1;
        for ($r = ""; $n >= 0; $n = intval($n / 26) - 1) {
            $r = chr($n % 26 + 0x41) . $r;
        }

        $cache[$index] = $r;
        return $r;
    }

    public static function excelCell(int $row = 0, int $column = 0, bool $absolute = false): string
    {
        $r = self::getLetter($column + 1);
        if ($absolute) {
            return '$' . $r . '$' . ($row + 1);
        }
        return $r . ($row + 1);
    }

    /**
     * This function takes an associative array of options or an array
     * where the first argument is the associative array
     * @param array<int,array<string,string>>|array<string,string> $opts
     * @param string|null $fallback
     * @return string|null
     */
    protected static function getExtensionFromOpts(array $opts, ?string $fallback = null): ?string
    {
        $options = Options::normalize($opts);
        $ext = $options['extension'] ?? $fallback;
        return is_string($ext) ? $ext : null;
    }

    /**
     * @param string $filename
     * @param mixed ...$opts
     * @return Generator<mixed>
     */
    public static function read(string $filename, ...$opts): Generator
    {
        $ext = self::getExtensionFromOpts($opts);
        $adapter = self::getAdapterFromOpts($opts, $ext);
        if (!$adapter) {
            $adapter = static::getAdapterForFile($filename, $ext);
        }
        return $adapter->readFile($filename, ...$opts);
    }

    /**
     * @param string $contents
     * @param string|null $ext
     * @param mixed ...$opts
     * @return Generator<mixed>
     */
    public static function readString(string $contents, ?string $ext = null, ...$opts): Generator
    {
        $ext = self::getExtensionFromOpts($opts, $ext);
        if ($ext === null) {
            $ext = self::getExtensionForContent($contents);
        }
        $adapter = self::getAdapterFromOpts($opts, $ext);
        if (!$adapter) {
            $adapter = static::getAdapter($ext);
        }
        return $adapter->readString($contents, ...$opts);
    }

    public static function write(iterable $data, string $filename, ...$opts): bool
    {
        $ext = self::getExtensionFromOpts($opts);
        $adapter = self::getAdapterFromOpts($opts, $ext);
        if (!$adapter) {
            $adapter = static::getAdapterForFile($filename, $ext);
        }
        return $adapter->writeFile($data, $filename, ...$opts);
    }

    public static function writeString(iterable $data, ?string $ext = null, ...$opts): string
    {
        $ext = self::getExtensionFromOpts($opts, $ext);
        $adapter = self::getAdapterFromOpts($opts, $ext);
        if (!$adapter && !$ext) {
            throw new Exception("No adapter or extension specified for string");
        }
        if (!$adapter) {
            $adapter = static::getAdapter($ext);
        }
        return $adapter->writeString($data, ...$opts);
    }

    /**
     * Write data to a stream resource instead of a filename.
     * Only adapters implementing StreamWriterInterface support this.
     *
     * @param iterable<array<mixed>> $data
     * @param string|null $ext
     * @param mixed ...$opts
     * @return resource The opened stream containing the data. The caller is responsible for closing it.
     */
    public static function writeStream(iterable $data, ?string $ext = null, ...$opts)
    {
        $ext = self::getExtensionFromOpts($opts, $ext);
        $adapter = self::getAdapterFromOpts($opts, $ext);
        if (!$adapter && !$ext) {
            throw new Exception("No adapter or extension specified for stream");
        }
        if (!$adapter) {
            $adapter = static::getAdapter($ext);
        }
        if (!$adapter instanceof StreamWriterInterface) {
            throw new BadMethodCallException(sprintf(
                '%s does not support stream writing',
                get_class($adapter)
            ));
        }
        return $adapter->writeStream($data, ...$opts);
    }

    public static function output(
        iterable $data,
        string $filename,
        ...$opts
    ): void {
        $ext = self::getExtensionFromOpts($opts);
        if ($ext) {
            $filename = self::ensureExtension($filename, $ext);
        }
        $adapter = self::getAdapterFromOpts($opts, $ext);
        if (!$adapter) {
            $adapter = static::getAdapterForFile($filename, $ext);
        }
        $adapter->output($data, $filename, ...$opts);
    }
}
