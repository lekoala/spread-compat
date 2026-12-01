<?php

declare(strict_types=1);

namespace LeKoala\SpreadCompat\Tests;

use Exception;
use PHPUnit\Framework\TestCase;
use LeKoala\SpreadCompat\Xlsx\Simple;
use LeKoala\SpreadCompat\SpreadCompat;
use LeKoala\SpreadCompat\Xlsx\Baresheet;
use LeKoala\SpreadCompat\Xlsx\Native;
use LeKoala\SpreadCompat\Xlsx\OpenSpout;
use LeKoala\SpreadCompat\Xlsx\PhpSpreadsheet;
use LeKoala\SpreadCompat\Xlsx\Xlswriter;

class SpreadCompatXlsxTest extends TestCase
{
    public function testColumnFormatsPreservePhoneNumbersAsText(): void
    {
        $rows = [[null, null, null, null, '+972543912345', '0012121234567', 12.5]];
        $bytes = SpreadCompat::writeString(
            $rows,
            extension: 'xlsx',
            columnFormats: ['E' => '@', 'F' => '@', 'G' => '0.00']
        );

        $file = SpreadCompat::stringToTempFile($bytes);
        try {
            $zip = new \ZipArchive();
            self::assertTrue($zip->open($file));
            $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
            $styles = $zip->getFromName('xl/styles.xml');
            $zip->close();
            self::assertMatchesRegularExpression('/<c r="E1" t="inlineStr" s="\d+">.*?\+972543912345/s', $sheet);
            self::assertMatchesRegularExpression('/<c r="F1" t="inlineStr" s="\d+">.*?0012121234567/s', $sheet);
            self::assertStringContainsString('formatCode="0.00"', $styles);
            self::assertMatchesRegularExpression('/<c r="G1" t="n" s="\d+"><v>12.5<\/v>/', $sheet);
            self::assertSame($rows[0][4], iterator_to_array(SpreadCompat::readString($bytes, 'xlsx'))[0][4]);
        } finally {
            unlink($file);
        }
    }

    public function testColumnFormatsWorkWithPhpSpreadsheet(): void
    {
        $bytes = SpreadCompat::writeString(
            [['+972543912345', 12.5]],
            extension: 'xlsx',
            adapter: SpreadCompat::PHP_SPREADSHEET,
            columnFormats: ['A' => '@', 'B' => '0.00']
        );
        $file = SpreadCompat::stringToTempFile($bytes);
        try {
            $book = (new \PhpOffice\PhpSpreadsheet\Reader\Xlsx())->load($file);
            $sheet = $book->getActiveSheet();
            self::assertSame('+972543912345', $sheet->getCell('A1')->getValue());
            self::assertSame('s', $sheet->getCell('A1')->getDataType());
            self::assertSame('@', $sheet->getStyle('A1')->getNumberFormat()->getFormatCode());
            self::assertSame('0.00', $sheet->getStyle('B1')->getNumberFormat()->getFormatCode());
        } finally {
            unlink($file);
        }
    }

    public function testOutputAcceptsColumnFormats(): void
    {
        ob_start();
        try {
            SpreadCompat::output(
                [['+972543912345']],
                'contacts',
                extension: 'xlsx',
                columnFormats: ['A' => '@']
            );
            $bytes = ob_get_contents();
        } finally {
            ob_end_clean();
        }
        self::assertIsString($bytes);
        self::assertSame('+972543912345', iterator_to_array(SpreadCompat::readString($bytes, 'xlsx'))[0][0]);
    }

    public function testFacadeCanReadXlsx()
    {
        $data = iterator_to_array(SpreadCompat::read(__DIR__ . '/data/basic.xlsx'));
        self::assertCount(1, $data);
        self::assertCount(3, $data[0]);
    }

    public function testOpenSpoutCanReadXlsx()
    {
        $openSpout = new OpenSpout();
        $data = iterator_to_array($openSpout->readFile(__DIR__ . '/data/empty.xlsx'));
        self::assertCount(0, $data, "Data is : " . json_encode($data));

        $openSpout = new OpenSpout();
        $data = iterator_to_array($openSpout->readFile(__DIR__ . '/data/basic.xlsx'));
        self::assertCount(1, $data, "Data is : " . json_encode($data));
        self::assertCount(3, $data[0]);

        $openSpout = new OpenSpout();
        $data = iterator_to_array($openSpout->readFile(__DIR__ . '/data/header.xlsx', assoc: true));
        self::assertCount(1, $data, "Data is : " . json_encode($data));
        self::assertCount(4, $data[0]);
    }

    public function testOpenSpoutCanWriteXlsx()
    {
        $openSpout = new OpenSpout();
        $string = $openSpout->writeString([
            [
                "john",
                "doe",
                "john.doe@example.com"
            ]
        ]);
        self::assertStringContainsString('[Content_Types].xml', $string);

        $openSpout = new OpenSpout();
        $string2 = $openSpout->writeString([
            [
                "firstname",
                "surname",
                "email"
            ],
            [
                "john",
                "doe",
                "john.doe@example.com"
            ]
        ], ...[
            'autofilter' => 'A1:C1',
            'freezePane' => 'A1',
        ]);
        self::assertStringContainsString('[Content_Types].xml', $string);
        self::assertNotEquals($string, $string2);

        $coordsOpenSpout = new OpenSpout();
        $coordsOpenSpout->autofilter = 'A1:C1';
        self::assertEquals([0, 1, 2, 1], $coordsOpenSpout->autofilterCoords());

        $coordsOpenSpout = new OpenSpout();
        $coordsOpenSpout->autofilter = 'AA10:ZZ100';
        self::assertEquals([26, 10, 701, 100], $coordsOpenSpout->autofilterCoords());

        $coordsOpenSpout = new OpenSpout();
        $coordsOpenSpout->autofilter = 'B2:D10';
        self::assertEquals([1, 2, 3, 10], $coordsOpenSpout->autofilterCoords());

        $coordsOpenSpout = new OpenSpout();
        $coordsOpenSpout->freezePane = 'A10';
        $string = $coordsOpenSpout->writeString([
            [
                "john",
                "doe",
                "john.doe@example.com"
            ]
        ]);
        self::assertStringContainsString('[Content_Types].xml', $string);

        $openSpout = new OpenSpout();
        $openSpout->creator = "test";
        $string = $openSpout->writeString([
            [
                "john",
                "doe",
                "john.doe@example.com"
            ]
        ]);
        self::assertStringContainsString('[Content_Types].xml', $string);
        $tmpFile = SpreadCompat::stringToTempFile($string);
        $props = SpreadCompat::excelProperties($tmpFile);

        // this does not seem to work with older open spout version but it's fairly minor
        $result = PHP_VERSION_ID > 80199 ? "test" : "";
        self::assertEquals($result, $props['creator']);
        self::assertNotEquals("OpenSpout", $props['creator']);
    }

    public function testSpreadsheetCanReadXlsx()
    {
        $PhpSpreadsheet = new PhpSpreadsheet();
        $data = iterator_to_array($PhpSpreadsheet->readFile(__DIR__ . '/data/empty.xlsx'));
        self::assertCount(0, $data);

        $PhpSpreadsheet = new PhpSpreadsheet();
        $data = iterator_to_array($PhpSpreadsheet->readFile(__DIR__ . '/data/basic.xlsx'));
        self::assertCount(1, $data);
        self::assertCount(3, $data[0]);

        $PhpSpreadsheet = new PhpSpreadsheet();
        $data = iterator_to_array($PhpSpreadsheet->readFile(__DIR__ . '/data/header.xlsx', assoc: true));
        self::assertCount(1, $data);
        self::assertCount(4, $data[0]);
    }

    public function testSpreadsheetCanWriteXlsx()
    {
        $openSpout = new PhpSpreadsheet();
        $string = $openSpout->writeString([
            [
                "john",
                "doe",
                "john.doe@example.com"
            ]
        ]);
        self::assertStringContainsString('[Content_Types].xml', $string);

        $openSpout = new PhpSpreadsheet();
        $string2 = $openSpout->writeString([
            [
                "fname",
                "sname",
                "email"
            ],
            [
                "john",
                "doe",
                "john.doe@example.com"
            ]
        ], ...[
            'autofilter' => 'A1:C1',
            'freezePane' => 'A1',
        ]);
        self::assertStringContainsString('[Content_Types].xml', $string);
        self::assertNotEquals($string, $string2);
    }

    public function testSpreadsheetDontSkipEmptyCols()
    {
        $PhpSpreadsheet = new PhpSpreadsheet();
        $PhpSpreadsheet->assoc = true;
        $data = $PhpSpreadsheet->readFile(__DIR__ . '/data/empty-col.xlsx');

        $arr = iterator_to_array($data);
        self::assertEquals([
            [
                'col1' => "v1",
                'col2' => "v2",
                'col3' => null,
                'col4' => "v4",
            ],
            [
                'col1' => "v1",
                'col2' => null,
                'col3' => null,
                'col4' => "v4",
            ],
            [
                'col1' => null,
                'col2' => "v2",
                'col3' => "v3",
                'col4' => null,
            ]
        ], $arr, "A row with an empty first cell should not be dropped");
    }

    public function testSpreadsheetAppliesDocumentProperties()
    {
        $PhpSpreadsheet = new PhpSpreadsheet();
        $string = $PhpSpreadsheet->writeString([
            [
                "john",
                "doe",
                "john.doe@example.com"
            ]
        ], ...[
            'creator' => 'test creator',
            'title' => 'test title',
            'subject' => 'test subject',
            'description' => 'test description',
            'keywords' => 'test keywords',
            'category' => 'test category',
        ]);

        $tmpFile = SpreadCompat::stringToTempFile($string);
        $props = SpreadCompat::excelProperties($tmpFile);
        unlink($tmpFile);

        self::assertEquals('test creator', $props['creator']);
        self::assertEquals('test title', $props['title']);
        self::assertEquals('test subject', $props['subject']);
        self::assertEquals('test description', $props['description']);
        self::assertEquals('test keywords', $props['keywords']);
        self::assertEquals('test category', $props['category']);
    }

    public function testSpreadsheetRoundtripsWrittenData()
    {
        $data = [
            ["fname", "sname", "email"],
            ["john", "doe", "john.doe@example.com"],
            ["jane", "doe", "jane.doe@example.com"],
        ];

        $writer = new PhpSpreadsheet();
        $string = $writer->writeString($data, ...[
            'autofilter' => 'A1:C1',
            'freezePane' => 'A2',
        ]);

        $tmpFile = SpreadCompat::stringToTempFile($string);
        $reader = new PhpSpreadsheet();
        $arr = iterator_to_array($reader->readFile($tmpFile));
        unlink($tmpFile);

        self::assertEquals($data, $arr, "Data written by PhpSpreadsheet should be read back unchanged");
    }

    public function testPhpSpreadsheetPreservesBlankHeadersTextAndCachedFormulas(): void
    {
        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setCellValue('A1', 'name');
        $sheet->setCellValue('B1', '');
        $sheet->setCellValue('A2', 'x');
        $sheet->setCellValueExplicit(
            'B2',
            '00123',
            \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING
        );
        $sheet->getStyle('B2')->getNumberFormat()->setFormatCode('[h]:mm:ss');

        $filename = SpreadCompat::getTempFilename() . '.xlsx';
        (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet))->save($filename);
        try {
            $reader = new PhpSpreadsheet();
            $rows = iterator_to_array($reader->readFile($filename, assoc: true));
            self::assertSame([['name' => 'x', '' => '00123']], $rows);
        } finally {
            unlink($filename);
        }

        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $spreadsheet->getActiveSheet()->setCellValue('A1', '=1+1');
        $filename = SpreadCompat::getTempFilename() . '.xlsx';
        (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet))->save($filename);
        try {
            $zip = new \ZipArchive();
            self::assertTrue($zip->open($filename));
            $xml = $zip->getFromName('xl/worksheets/sheet1.xml');
            $zip->deleteName('xl/worksheets/sheet1.xml');
            $zip->addFromString(
                'xl/worksheets/sheet1.xml',
                str_replace('<v>2</v>', '<v>5</v>', $xml)
            );
            $zip->close();

            $reader = new PhpSpreadsheet();
            $rows = iterator_to_array($reader->readFile($filename));
            self::assertSame([['5']], $rows);
        } finally {
            unlink($filename);
        }
    }

    /**
     * Since PhpSpreadsheet 5.0, integers longer than 15 digits are stored as strings
     * by the default value binder, to avoid float precision loss on large identifiers
     * (phone numbers, INAMI numbers, external ids, etc). PhpSpreadsheet 1.x has no
     * such safeguard, so this only applies to PhpSpreadsheet 5.x.
     */
    public function testSpreadsheetPreservesLargeIntegersAsStrings()
    {
        $installedVersion = \Composer\InstalledVersions::getVersion('phpoffice/phpspreadsheet');
        if ($installedVersion === null || version_compare($installedVersion, '5.0.0', '<')) {
            self::markTestSkipped('Requires PhpSpreadsheet >= 5.0');
        }

        $bigNumber = 12345678901234567; // 17 digits, as an actual int

        $writer = new PhpSpreadsheet();
        $string = $writer->writeString([
            ["id", "name"],
            [$bigNumber, "john"],
        ]);

        $tmpFile = SpreadCompat::stringToTempFile($string);
        $reader = new PhpSpreadsheet();
        $arr = iterator_to_array($reader->readFile($tmpFile, assoc: true));
        unlink($tmpFile);

        self::assertSame(
            '12345678901234567',
            $arr[0]['id'],
            "A 17-digit identifier must round-trip exactly as a string, " .
            "without float precision loss or scientific notation"
        );
    }

    public function testXlswriterCanReadXlsx()
    {
        if (!extension_loaded('xlswriter')) {
            self::markTestSkipped('xlswriter extension not available');
        }

        $xlswriter = new Xlswriter();
        $data = iterator_to_array($xlswriter->readFile(__DIR__ . '/data/empty.xlsx'));
        self::assertCount(0, $data);

        $xlswriter = new Xlswriter();
        $data = iterator_to_array($xlswriter->readFile(__DIR__ . '/data/basic.xlsx'));
        self::assertCount(1, $data);
        self::assertCount(3, $data[0]);

        $xlswriter = new Xlswriter();
        $data = iterator_to_array($xlswriter->readFile(__DIR__ . '/data/header.xlsx', assoc: true));
        self::assertCount(1, $data);
        self::assertCount(4, $data[0]);
    }

    public function testXlswriterDontSkipEmptyCols()
    {
        if (!extension_loaded('xlswriter')) {
            self::markTestSkipped('xlswriter extension not available');
        }

        $xlswriter = new Xlswriter();
        $xlswriter->assoc = true;
        $data = $xlswriter->readFile(__DIR__ . '/data/empty-col.xlsx');

        $arr = iterator_to_array($data);
        self::assertEquals([
            [
                'col1' => "v1",
                'col2' => "v2",
                'col3' => null,
                'col4' => "v4",
            ],
            [
                'col1' => "v1",
                'col2' => null,
                'col3' => null,
                'col4' => "v4",
            ],
            [
                'col1' => null,
                'col2' => "v2",
                'col3' => "v3",
                'col4' => null,
            ]
        ], $arr, "A row with an empty first cell should not be dropped");
    }

    public function testXlswriterCanWriteXlsx()
    {
        if (!extension_loaded('xlswriter')) {
            self::markTestSkipped('xlswriter extension not available');
        }

        $xlswriter = new Xlswriter();
        $string = $xlswriter->writeString([
            [
                "firstname",
                "surname",
                "email"
            ],
            [
                "john",
                "doe",
                "john.doe@example.com"
            ]
        ]);
        self::assertStringContainsString('[Content_Types].xml', $string);

        $xlswriter = new Xlswriter();
        $data = iterator_to_array($xlswriter->readString($string, assoc: true));
        self::assertEquals([
            [
                'firstname' => "john",
                'surname' => "doe",
                'email' => "john.doe@example.com",
            ]
        ], $data);
    }

    public function testXlswriterReadDates()
    {
        if (!extension_loaded('xlswriter')) {
            self::markTestSkipped('xlswriter extension not available');
        }

        $xlswriter = new Xlswriter();
        $xlswriter->assoc = true;
        $data = $xlswriter->readFile(__DIR__ . '/data/date.xlsx');

        $arr = iterator_to_array($data);

        $firstRow = $arr[0];
        self::assertEquals('2016-10-14', $firstRow['BirthDate']);
        self::assertEquals('2025-01-01 10:00:00', $firstRow['Created']);
        self::assertEquals('10:00:00', $firstRow['BestTime']);
    }

    public function testSimpleCanReadXlsx()
    {
        $Simple = new Simple();
        $data = iterator_to_array($Simple->readFile(__DIR__ . '/data/empty.xlsx'));
        self::assertCount(0, $data);

        $Simple = new Simple();
        $data = iterator_to_array($Simple->readFile(__DIR__ . '/data/basic.xlsx'));
        self::assertCount(1, $data);
        self::assertCount(3, $data[0]);

        $Simple = new Simple();
        $data = iterator_to_array($Simple->readFile(__DIR__ . '/data/header.xlsx', assoc: true));
        self::assertCount(1, $data);
        self::assertCount(4, $data[0]);
    }

    public function testSimpleDontSkipEmptyCols()
    {
        $Simple = new Simple();
        $Simple->assoc = true;
        $data = $Simple->readFile(__DIR__ . '/data/empty-col.xlsx');

        $arr = iterator_to_array($data);
        self::assertEquals([
            [
                'col1' => "v1",
                'col2' => "v2",
                'col3' => "",
                'col4' => "v4",
            ],
            [
                'col1' => "v1",
                'col2' => "",
                'col3' => "",
                'col4' => "v4",
            ],
            [
                'col1' => "",
                'col2' => "v2",
                'col3' => "v3",
                'col4' => "",
            ]
        ], $arr, "A row with an empty first cell should not be dropped");
    }

    public function testSimpleCanWriteXlsx()
    {
        $openSpout = new Simple();
        $string = $openSpout->writeString([
            [
                "john",
                "doe",
                "john.doe@example.com"
            ]
        ]);
        self::assertStringContainsString('[Content_Types].xml', $string);

        $openSpout = new Simple();
        $string2 = $openSpout->writeString([
            [
                "fname",
                "sname",
                "email"
            ],
            [
                "john",
                "doe",
                "john.doe@example.com"
            ]
        ], ...[
            'autofilter' => 'A1:C1',
            'freezePane' => 'A1',
        ]);
        self::assertStringContainsString('[Content_Types].xml', $string);
        self::assertNotEquals($string, $string2);
    }

    public function testNativeCanReadXlsx()
    {
        $Native = new Native();
        $data = iterator_to_array($Native->readFile(__DIR__ . '/data/empty.xlsx'));
        self::assertCount(0, $data);

        $Native = new Native();
        $data = iterator_to_array($Native->readFile(__DIR__ . '/data/basic.xlsx'));
        self::assertCount(1, $data);
        self::assertCount(3, $data[0]);

        $Native = new Native();
        $data = iterator_to_array($Native->readFile(__DIR__ . '/data/header.xlsx', assoc: true));
        self::assertCount(1, $data);
        self::assertCount(4, $data[0]);
    }

    public function testNativeCanWriteXlsx()
    {
        $Native = new Native();
        $string = $Native->writeString([
            [
                "john",
                "doe",
                "john.doe@example.com"
            ]
        ]);
        self::assertStringContainsString('[Content_Types].xml', $string);

        $decoded = $Native->readString($string);
        $decodedString = json_encode(iterator_to_array($decoded));
        self::assertStringContainsString('john.doe@example.com', $decodedString);

        $Native = new Native();
        $string2 = $Native->writeString([
            [
                "fname",
                "sname",
                "email"
            ],
            [
                "john",
                "doe",
                "john.doe@example.com"
            ]
        ], ...[
            'autofilter' => 'A1:C1',
            'freezePane' => 'A1',
        ]);
        self::assertStringContainsString('[Content_Types].xml', $string);
        self::assertNotEquals($string, $string2);

        // The same, but with stream
        $Native = new Native();
        $Native->stream = true;
        $string = $Native->writeString([
            [
                "john",
                "doe",
                "john.doe@example.com"
            ]
        ]);
        self::assertStringContainsString('[Content_Types].xml', $string);

        $Native = new Native();
        $string2 = $Native->writeString([
            [
                "fname",
                "sname",
                "email"
            ],
            [
                "john",
                "doe",
                "john.doe@example.com"
            ]
        ], ...[
            'autofilter' => 'A1:C1',
            'freezePane' => 'A1',
            'stream' => true,
        ]);
        self::assertStringContainsString('[Content_Types].xml', $string);
        self::assertNotEquals($string, $string2);
    }

    public function testTempFileWorks()
    {
        $tempFile = __DIR__ . '/data/demo-tmp-file.xlsx';
        $Native = new Native();
        $decoded = $Native->readFile($tempFile);
        $decodedString = json_encode(iterator_to_array($decoded));
        self::assertStringContainsString('john.doe@example.com', $decodedString);
    }

    public function testNativeCanWriteFile()
    {
        $tempFile = sys_get_temp_dir() . '/tmp_' . time() . '.xlsx';
        $Native = new Native();
        $res = $Native->writeFile([
            [
                "fname",
                "sname",
                "email"
            ],
            [
                "john",
                "doe",
                "john.doe@example.com"
            ]
        ], $tempFile);

        self::assertTrue($res);
        self::assertTrue(is_file($tempFile));

        $string = file_get_contents($tempFile);
        self::assertStringContainsString('[Content_Types].xml', $string);

        $decoded = $Native->readFile($tempFile);
        $decodedString = json_encode(iterator_to_array($decoded));
        self::assertStringContainsString('john.doe@example.com', $decodedString);

        unlink($tempFile);
    }

    public function testNativeCanWriteToRegularFolder()
    {
        $data = [
            [
                "fname",
                "sname",
                "email"
            ],
            [
                "john",
                "doe",
                "john.doe@example.com"
            ]
        ];
        $tempFile = __DIR__ . '/dest/tmp_' . time() . '.xlsx';
        $tempDir = dirname($tempFile);
        if (is_dir($tempDir)) {
            array_map('unlink', glob("$tempDir/*.*"));
            rmdir($tempDir);
        }
        mkdir($tempDir, 0777, true);

        $Native = new Native();
        $res = $Native->writeFile($data, $tempFile);

        $string = file_get_contents($tempFile);
        self::assertStringContainsString('[Content_Types].xml', $string);

        $decoded = $Native->readFile($tempFile);
        $decodedString = json_encode(iterator_to_array($decoded));
        self::assertStringContainsString('john.doe@example.com', $decodedString);

        $Native = new Native();
        $Native->tempPath = $tempDir; // use tempDir as tempPath instead of root
        $res = $Native->writeFile($data, $tempFile);

        $string = file_get_contents($tempFile);
        self::assertStringContainsString('[Content_Types].xml', $string);

        $decoded = $Native->readFile($tempFile);
        $decodedString = json_encode(iterator_to_array($decoded));
        self::assertStringContainsString('john.doe@example.com', $decodedString);

        unlink($tempFile);
        rmdir($tempDir);
    }

    public function testNativeDontSkipEmptyCols()
    {
        $Native = new Native();
        $Native->assoc = true;
        $data = $Native->readFile(__DIR__ . '/data/empty-col.xlsx');

        $arr = iterator_to_array($data);
        self::assertEquals([
            [
                'col1' => "v1",
                'col2' => "v2",
                'col3' => null,
                'col4' => "v4",
            ],
            [
                'col1' => "v1",
                'col2' => null,
                'col3' => null,
                'col4' => "v4",
            ],
            [
                'col1' => null,
                'col2' => "v2",
                'col3' => "v3",
                'col4' => null,
            ]
        ], $arr);

        $Native = new Native();
        $Native->assoc = true;
        $data = $Native->readFile(__DIR__ . '/data/empty-col-2.xlsx');

        $arr = iterator_to_array($data);
        self::assertEquals([
            [
                'col1' => "v1",
                'col2' => "v2",
                'col3' => null,
                'col4' => "v4",
                'col5' => null,
                'col6' => null,
                'col7' => null,
            ],
            [
                'col1' => "v1",
                'col2' => null,
                'col3' => null,
                'col4' => "v4",
                'col5' => null,
                'col6' => null,
                'col7' => null,
            ],
            [
                'col1' => null,
                'col2' => "v2",
                'col3' => "v3",
                'col4' => null,
                'col5' => null,
                'col6' => null,
                'col7' => null,
            ]
        ], $arr);

        $Native = new Native();
        $data = $Native->readFile(__DIR__ . '/data/empty-col-2.xlsx');

        $arr = iterator_to_array($data);
        self::assertEquals([
            [
                'col1',
                'col2',
                'col3',
                'col4',
                'col5',
                'col6',
                'col7',
            ],
            [
                "v1",
                "v2",
                null,
                "v4",
                null,
                null,
                null,
            ],
            [
                "v1",
                null,
                null,
                "v4",
                null,
                null,
                null,
            ],
            [
                null,
                "v2",
                "v3",
                null,
                null,
                null,
                null,
            ]
        ], $arr);
    }

    public function testNativeThrowProperExceptions()
    {
        $Native = new Native();
        $Native->assoc = true;

        $filename = __DIR__ . '/data/invalid-file.xlsx';
        $this->expectException(Exception::class);
        $data = $Native->readFile($filename);
        $arr = iterator_to_array($data); // triggers reading file
    }

    public function testNativeDates()
    {
        $Native = new Native();
        $Native->assoc = true;
        $data = $Native->readFile(__DIR__ . '/data/date.xlsx');

        $arr = iterator_to_array($data);

        $firstRow = $arr[0];
        self::assertSame('2016-10-14', $firstRow['BirthDate']);
        self::assertSame('2025-01-01 10:00:00', $firstRow['Created']);
        self::assertEquals('10:00:00', $firstRow['BestTime']);

        // Test that it works even for silly dates
        self::assertSame('1545-01-15', $arr[1]['BirthDate']);
        self::assertSame('2955-12-10', $arr[2]['BirthDate']);
        self::assertSame('1242-09-16', $arr[3]['BirthDate']);
        self::assertSame('1742-09-16', $arr[4]['BirthDate']);
        self::assertSame('1900-09-16', $arr[5]['BirthDate']);
        self::assertSame('1899-09-16', $arr[6]['BirthDate']);
        self::assertSame('4111-09-16', $arr[7]['BirthDate']);
        self::assertTrue('' === $arr[8]['BirthDate']); // it has no t attribute so it is simply a string

        // Invalid dates are treated as strings
        self::assertEquals('00/00/0000', $arr[9]['BirthDate']);

        foreach (range(1, 31) as $i) {
            $r = $arr[9 + $i];
            if ($r['Surname'] === 'buggy') {
                continue;
            }
            self::assertSame('1899-09-16', $r['BirthDate'], "Failed format $i");
        }
    }

    public function testNativeDurations()
    {
        $Native = new Native();
        $Native->assoc = true;
        $data = $Native->readFile(__DIR__ . '/data/duration-zero.xlsx');

        // $Simple = new Simple();
        // $Simple->assoc = true;
        // $data2 = $Simple->readFile(__DIR__ . '/data/duration-zero.xlsx');

        // Styles : 4 styles, so s=0 is general
        // t=n s=0 => <numFmt numFmtId="164" formatCode="General"/>
        // t=n s=1 => <numFmt numFmtId="165" formatCode="yyyy\-mm\-dd"/>
        // t=n s=2 => <numFmt numFmtId="166" formatCode="@"/>

        $arr = iterator_to_array($data);
        // $arr2 = iterator_to_array($data2);

        // var_dump($arr);
        // var_dump($arr2);
        // die();

        // Even when starting with empty columns, it should return
        self::assertCount(2, $arr);

        $row1 = [
            "Title" => "My Title",
            "Date" => '2020-09-24',
            "Start" => "08:00",
            "Duration" => '610',
            "Names" => '',
            "Boolean" => '1',
            "Extra Title" => '',
        ];
        self::assertSame($row1, $arr[0]);

        $Native = new Native();
        $Native->assoc = true;
        $data = $Native->readFile(__DIR__ . '/data/duration.xlsx');

        // $Simple = new Simple();
        // $Simple->assoc = true;
        // $data2 = $Simple->readFile(__DIR__ . '/data/duration.xlsx');

        // Styles : 3 styles, so s=1 is general
        // t=n s=1 => <numFmt numFmtId="164" formatCode="General"/>
        // t=n s=2 => <numFmt numFmtId="165" formatCode="yyyy\-mm\-dd"/>
        // t=n s=3 => <numFmt numFmtId="166" formatCode="@"/>

        self::assertTrue(Native::isDateTimeFormatCode('yyyy\-mm\-dd'));

        $arr = iterator_to_array($data);
        // $arr2 = iterator_to_array($data2);

        // Even when starting with empty columns, it should return
        self::assertCount(3, $arr);

        $row1 = [
            "Title" => "My title",
            "Date" => '2020-09-24',
            "Start" => "08:00",
            "Duration" => '610',
            "Names" => '',
            "Boolean" => '1',
            "Extra column" => "",
        ];
        self::assertSame($row1, $arr[0]);

        $row3 = [
            "Title" => "",
            "Date" => '2020-10-07',
            "Start" => "16:20",
            "Duration" => '40',
            "Names" => 'smith, john',
            "Boolean" => '0',
            "Extra column" => "My title",
        ];
        self::assertSame($row3, $arr[2]);
    }

    public function testConvertTime()
    {
        $t = 45834.614583333;
        $t2 = '45834.614583333';
        self::assertEquals('2025-06-26 14:45:00', SpreadCompat::excelTimeToDate($t));
        self::assertEquals('2025-06-26 14:45:00', SpreadCompat::excelTimeToDate($t2));
    }

    public function testBaresheetWritesHeadersAndMeta()
    {
        $baresheet = new Baresheet();
        $data = [
            ['john', 'doe'],
            ['jane', 'roe'],
        ];
        $string = $baresheet->writeString(
            $data,
            headers: ['firstname', 'surname'],
            creator: 'test',
            title: 'My title',
            language: 'fr-FR'
        );
        self::assertNotEmpty($string);

        $decoded = iterator_to_array($baresheet->readString($string, assoc: true));
        self::assertEquals('john', $decoded[0]['firstname']);
        self::assertEquals('jane', $decoded[1]['firstname']);

        $tmpFile = SpreadCompat::stringToTempFile($string);
        $props = SpreadCompat::excelProperties($tmpFile);
        self::assertEquals('test', $props['creator']);
        self::assertEquals('My title', $props['title']);
        unlink($tmpFile);
    }

    public function testBaresheetWritesHeadersToFile()
    {
        $baresheet = new Baresheet();
        $data = [
            ['john', 'doe'],
            ['jane', 'roe'],
        ];
        $tmpFile = SpreadCompat::getTempFilename() . '.xlsx';
        $baresheet->writeFile($data, $tmpFile, headers: ['firstname', 'surname'], creator: 'test');
        $decoded = iterator_to_array($baresheet->readFile($tmpFile, assoc: true));
        self::assertEquals('john', $decoded[0]['firstname']);

        $props = SpreadCompat::excelProperties($tmpFile);
        self::assertEquals('test', $props['creator']);
        unlink($tmpFile);
    }

    public function testBaresheetKeepsNumericStringsAndCanonicalNumbers()
    {
        $baresheet = new Baresheet();
        $string = $baresheet->writeString([
            ['quantity' => '42', 'count' => 42],
        ]);

        $decoded = iterator_to_array($baresheet->readString($string, assoc: true));
        self::assertSame('42', $decoded[0]['quantity']);
        self::assertSame('42', $decoded[0]['count']);
    }
}
