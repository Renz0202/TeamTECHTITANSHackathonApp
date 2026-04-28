<?php

declare(strict_types=1);

require_once __DIR__ . '/../../app/core/auth.php';

authRequireRole(['registrar', 'superadmin']);

$format = strtolower(trim((string) ($_GET['format'] ?? 'xlsx')));

$rows = [
    ['STUDENT NO', 'LAST NAME', 'FIRST NAME', 'MIDDLE NAME', 'SUFF', 'COURSE', 'YEAR LEV', 'UN', 'SECTION', 'SUBJECT', 'SUBJECT COD', 'FACULTY', 'SY', 'SEM'],
    ['2026-03-00001', 'Dela Cruz', 'Juan', '', '', 'BSIT', '3', '3', 'III-Block', 'Introduction to Computing', 'CC101', 'GRC 0326-001', '2025-2026', '1'],
    ['2026-03-00001', 'Dela Cruz', 'Juan', '', '', 'BSIT', '3', '3', 'III-Block', 'Computer Programming 1', 'CC102', 'GRC 0326-002', '2025-2026', '1'],
    ['2026-03-00002', 'Santos', 'Maria', '', '', 'BSIT', '2', '3', 'Irregular', 'Introduction to Computing', 'CC101', 'GRC 0326-001', '2025-2026', '2'],
];

if ($format === 'csv') {
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="registrar_student_enrollment_template.csv"');

    $out = fopen('php://output', 'wb');
    if ($out === false) {
        http_response_code(500);
        echo 'Unable to generate CSV template right now.';
        exit;
    }

    fwrite($out, "\xEF\xBB\xBF");
    foreach ($rows as $row) {
        fputcsv($out, $row);
    }
    fclose($out);
    exit;
}

function xlsxEscape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_XML1, 'UTF-8');
}

function xlsxColumnRef(int $index): string
{
    $index++;
    $letters = '';
    while ($index > 0) {
        $mod = ($index - 1) % 26;
        $letters = chr(65 + $mod) . $letters;
        $index = intdiv($index - 1, 26);
    }

    return $letters;
}

function xlsxBuildSharedStrings(array $rows): array
{
    $indexByText = [];
    $strings = [];

    foreach ($rows as $row) {
        foreach ($row as $cell) {
            $text = (string) $cell;
            if (isset($indexByText[$text])) {
                continue;
            }
            $indexByText[$text] = count($strings);
            $strings[] = $text;
        }
    }

    return [$indexByText, $strings];
}

function xlsxBuildSheetXml(array $rows, array $sharedIndex): string
{
    $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
    $xml .= '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>';

    foreach ($rows as $r => $row) {
        $rowNum = $r + 1;
        $xml .= '<row r="' . $rowNum . '">';
        foreach ($row as $c => $cell) {
            $ref = xlsxColumnRef($c) . $rowNum;
            $idx = $sharedIndex[(string) $cell] ?? 0;
            $xml .= '<c r="' . xlsxEscape($ref) . '" t="s"><v>' . $idx . '</v></c>';
        }
        $xml .= '</row>';
    }

    $xml .= '</sheetData></worksheet>';
    return $xml;
}

function xlsxBuildSharedStringsXml(array $strings): string
{
    $count = count($strings);
    $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
    $xml .= '<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" count="' . $count . '" uniqueCount="' . $count . '">';
    foreach ($strings as $text) {
        $xml .= '<si><t>' . xlsxEscape((string) $text) . '</t></si>';
    }
    $xml .= '</sst>';

    return $xml;
}

if (!class_exists('ZipArchive')) {
    http_response_code(500);
    echo 'ZipArchive is required to generate the Excel template.';
    exit;
}

[$sharedIndex, $sharedStrings] = xlsxBuildSharedStrings($rows);
$sheetXml = xlsxBuildSheetXml($rows, $sharedIndex);
$sharedStringsXml = xlsxBuildSharedStringsXml($sharedStrings);

$contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
    . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
    . '<Default Extension="xml" ContentType="application/xml"/>'
    . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
    . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
    . '<Override PartName="/xl/sharedStrings.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sharedStrings+xml"/>'
    . '</Types>';

$rootRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
    . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
    . '</Relationships>';

$workbookXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
    . '<sheets><sheet name="Template" sheetId="1" r:id="rId1"/></sheets>'
    . '</workbook>';

$workbookRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
    . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
    . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/sharedStrings" Target="sharedStrings.xml"/>'
    . '</Relationships>';

$tmpXlsx = tempnam(sys_get_temp_dir(), 'grc_tpl_');
if ($tmpXlsx === false) {
    http_response_code(500);
    echo 'Unable to create temporary file for Excel template.';
    exit;
}

$zip = new ZipArchive();
if ($zip->open($tmpXlsx, ZipArchive::OVERWRITE) !== true) {
    @unlink($tmpXlsx);
    http_response_code(500);
    echo 'Unable to build Excel template right now.';
    exit;
}

$zip->addFromString('[Content_Types].xml', $contentTypes);
$zip->addFromString('_rels/.rels', $rootRels);
$zip->addFromString('xl/workbook.xml', $workbookXml);
$zip->addFromString('xl/_rels/workbook.xml.rels', $workbookRels);
$zip->addFromString('xl/worksheets/sheet1.xml', $sheetXml);
$zip->addFromString('xl/sharedStrings.xml', $sharedStringsXml);
$zip->close();

header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="registrar_student_enrollment_template.xlsx"');
header('Content-Length: ' . (string) filesize($tmpXlsx));

$in = fopen($tmpXlsx, 'rb');
if ($in === false) {
    @unlink($tmpXlsx);
    http_response_code(500);
    echo 'Unable to stream Excel template right now.';
    exit;
}

fpassthru($in);
fclose($in);
@unlink($tmpXlsx);
exit;
