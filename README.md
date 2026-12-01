# Spread Compat

> A unified API for fast CSV, XLSX and ODS import/export in PHP

Powered by Baresheet by default, with adapters for PhpSpreadsheet, OpenSpout, Xlswriter, League CSV and SimpleXLSX.

## Why use this ?

Importing/exporting csv data is a very common task in web development. While it's a very efficient format, it's also
somewhat difficult for end users that are used to Excel. This is why you often end up accepting also xlsx or ods format as a import/export target.

Ideally, importing single sheets of csv, excel or ods should be just a matter of changing an adapter. Thankfully, this package does just this :-)

## Supported packages

**Baresheet 1.x (recommended/default):** the reference adapter for Spread Compat. Fast, memory-efficient CSV, XLSX and ODS import/export with streaming support and a consistent API across all three formats. It covers the typical single-sheet import/export use cases Spread Compat is designed for.
[https://github.com/lekoala/baresheet](https://github.com/lekoala/baresheet)

Xlswriter: specialized XLSX performance option backed by the C extension. Particularly useful when maximum XLSX write performance is required.
[https://github.com/viest/php-ext-xlswriter](https://github.com/viest/php-ext-xlswriter)

OpenSpout: fast csv, excel (xlsx) and ods import/export. A good interoperability option for projects that already use it.
[https://github.com/openspout/openspout](https://github.com/openspout/openspout)

League CSV: very fast csv import/export. Can read streams. A natural choice for existing League CSV users.
[https://github.com/thephpleague/csv](https://github.com/thephpleague/csv)

PhpSpreadsheet: excel (xls, xlsx) and ods and csv import/export with advanced features such as complex formatting, formulas or workbook manipulation. The only adapter covering legacy `.xls`. If you need those advanced spreadsheet features, PhpSpreadsheet may be a better fit.
[https://github.com/PHPOffice/PhpSpreadsheet](https://github.com/PHPOffice/PhpSpreadsheet)

SimpleXLSX: lightweight xlsx import/export. A simple alternative for existing users.
[https://github.com/shuchkin/simplexlsx](https://github.com/shuchkin/simplexlsx)
[https://github.com/shuchkin/simplexlsxgen](https://github.com/shuchkin/simplexlsxgen)

**Baresheet is the reference implementation and the recommended default for CSV, XLSX and ODS.** It provides the best overall fit for Spread Compat's single-sheet import/export use case: fast reads and writes, low memory usage, streaming support, and consistent behavior across formats.

Other adapters remain available for projects that already depend on them or need capabilities outside Baresheet's scope.

```php
// Override the default when you specifically need another adapter
SpreadCompat::$preferredXlsxAdapter = SpreadCompat::XLSWRITER;
```

## Using the facade

While you can use individual adapters, it's very likely you don't want to bother too much
how your files are read and written. This package provides a simple facade with static
methods in order to read and write files.

Please note that read methods return a `Generator`. If you want an array, you need to use `iterator_to_array`.

```php
$data = iterator_to_array(SpreadCompat::read('myfile.csv'));

// or
foreach(SpreadCompat::read('myfile.xlsx') as $row) {
    // Do something
}

// or even
foreach(SpreadCompat::read('myfile.ods') as $row) {
    // Do something
}
```

## Output to browser

This package includes a simple way to leverage output to browser type of functionnality.

Some adapters allow you to stream directly the response.

```php
SpreadCompat::output($data, 'myfile.csv');
exit();
```

For XLSX exports, `columnFormats` accepts Excel column letters and number format codes.
Use `@` for text columns such as phone numbers: numeric-looking strings are written as
text cells, preserving a leading `+` or zero. This option is supported by the default
Baresheet adapter and PhpSpreadsheet. Baresheet applies the formats while writing,
so `output()` can still stream the XLSX.

```php
SpreadCompat::output(
    $data,
    'contacts',
    extension: 'xlsx',
    columnFormats: ['E' => '@', 'F' => '@', 'G' => '0.00']
);
```

With the Baresheet adapter, `forceText: true` writes every non-empty XLSX or ODS
value as spreadsheet text, including numbers, booleans, dates and times. Use it
when the columns needing text cannot be identified in advance:

```php
SpreadCompat::output($data, 'contacts', extension: 'xlsx', forceText: true);
```

Spread Compat normalizes values when reading. Changing the file format or the
underlying adapter should not require changing application code: recognized
spreadsheet values are exposed using Baresheet's canonical text representation.

| Decoded value | Canonical representation |
| --- | --- |
| Integer `42` | `"42"` |
| Float `12.5` | `"12.5"` |
| Boolean `true` / `false` | `"1"` / `"0"` |
| Date | `"2026-11-30"` |
| Date and time | `"2026-11-30 15:30:00"` |
| Time | `"15:30:00"` |
| Text `"00123"` | `"00123"` |

Normalization is lazy and row by row, so streaming reads are preserved. CSV is
already text-based and therefore needs no conversion. Writers still respect PHP
types: with the Baresheet adapter, numeric-looking strings remain text cells
while native integers, floats, booleans, dates and times are written using their
spreadsheet types (`inferNumericStrings` remains disabled).

Some low-level engine limitations remain visible at the edges. PhpSpreadsheet
and xlswriter cannot always distinguish an empty cell from a missing cell and
may return `null` where other adapters return an empty string. OpenSpout's ODS reader before 5.11
incorrectly decodes `office:boolean-value="false"` as `true`. Padding and
reconstruction of absent trailing cells can also vary slightly by adapter.
The boolean and empty-cell divergences are covered explicitly by the contract
tests rather than hidden behind adapter-specific application code.

## Streaming

Reading and writing already streams row by row: read methods return a `Generator` and write
methods accept any `iterable`, so large datasets never need to be loaded in memory at once.

```php
// Rows are read lazily
foreach (SpreadCompat::read('large.xlsx') as $row) {
    // Do something
}

// Rows are written lazily
SpreadCompat::write($rowsGenerator, 'large.csv');
```

For adapters that support it (Baresheet for CSV/XLSX/ODS by default), `writeStream()` writes
the document to a stream resource instead of a filename:

```php
$stream = SpreadCompat::writeStream($rows, 'xlsx');

try {
    // PSR-7, storage API, attachment, ...
} finally {
    fclose($stream);
}
```

If the selected adapter cannot write to a stream, a `BadMethodCallException` is thrown. For real
browser streaming, use `output()` instead.

## Configure

### Using named arguments

This package accepts options using ...opts, this means you can freely use named arguments or pass an array.

```php
$data = iterator_to_array(SpreadCompat::read('myfile.csv', assoc: true));

// or
$data = iterator_to_array(SpreadCompat::read('myfile.csv', ...$opts));
```

### Using options object

You can also use the `Options` class that regroups all available options for all adapters. `Options` validates option names, while individual adapters silently ignore known options they do not support.

```php
$options = new Options();
$options->separator = ";";
$data = iterator_to_array(SpreadCompat::read('myfile.csv', $options));
```

## Setting the adapter

Instead of relying on the static variables, you can choose which adapter to use:

```php
$csvData = SpreadCompat::readString($csv, adapter: SpreadCompat::BARESHEET);
// or
$options = new Options();
$options->adapter = SpreadCompat::BARESHEET;
$csvData = SpreadCompat::readString($csv, $options);
```

## Security

### CSV Formula Injection

When exporting to CSV, cell values starting with `=`, `+`, `-`, `@`, `\t`, or `\r` can be interpreted as formulas by spreadsheet software like Excel. This is known as [CSV Formula Injection](https://owasp.org/www-community/attacks/CSV_Injection).

By default, this library does NOT escape these characters to ensure that the data is not altered and remains compatible with other tools that may expect raw data.

If you are generating CSV files for end users to open in Excel and want to protect them from potential formula injection, you should enable the `escapeFormulas` option:

```php
SpreadCompat::write($data, 'myfile.csv', escapeFormulas: true);
```

This will prepend a single quote (`'`) to any cell value that could be interpreted as a formula.

## Worksheets

This package supports only 1 worksheet, as it is meant to be able to replace csv by xlsx or vice versa

## Benchmarks

Since we can compare our solutions, there is a built in bench script. You can check the results here

- [read benchmark](docs/bench-read.md)
- [write benchmark](docs/bench-write.md)

For simple imports/exports, it's very clear that using the Baresheet adapter is the fastest overall choice.
