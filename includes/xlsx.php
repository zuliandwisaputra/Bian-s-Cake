<?php
/**
 * Penulis file Excel (.xlsx) sederhana tanpa library tambahan (butuh ekstensi PHP zip, bawaan Laragon).
 *
 *   $bytes = xlsx_build([
 *       ['name' => 'Pesanan', 'title' => 'Laporan ...', 'columns' => [
 *           ['label' => 'No.', 'type' => 'int', 'width' => 8],
 *           ['label' => 'Tanggal', 'type' => 'datetime', 'width' => 18],   // 'Y-m-d H:i:s'
 *           ['label' => 'Total', 'type' => 'money', 'width' => 16],
 *       ], 'rows' => [[1, '2026-11-14 10:00:00', 250000], ...], 'total_row' => ['Total', '', 250000]],
 *   ]);
 *
 * Jenis kolom: text, int, money (format Rp), percent (0-100), date ('Y-m-d'), datetime ('Y-m-d H:i:s').
 * Satu sel boleh menimpa jenis kolomnya: ['v' => 250000, 't' => 'money'].
 * Angka & tanggal disimpan sebagai angka asli Excel sehingga bisa dijumlah, diurutkan, dan difilter.
 */

if (!function_exists('xlsx_available')) {
    function xlsx_available(): bool
    {
        return class_exists('ZipArchive');
    }
}

if (!function_exists('xlsx_col')) {
    /** Nomor kolom (0 = A) -> huruf kolom Excel. */
    function xlsx_col(int $i): string
    {
        $s = '';
        for ($n = $i + 1; $n > 0; $n = intdiv($n - 1, 26)) {
            $s = chr(65 + ($n - 1) % 26) . $s;
        }
        return $s;
    }
}

if (!function_exists('xlsx_esc')) {
    function xlsx_esc(string $s): string
    {
        // Buang karakter kontrol yang tidak sah di XML
        $s = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $s);
        return htmlspecialchars($s, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }
}

if (!function_exists('xlsx_serial')) {
    /** 'Y-m-d' atau 'Y-m-d H:i:s' -> nomor seri tanggal Excel, null bila kosong/tidak sah. */
    function xlsx_serial($value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }
        $utc = new DateTimeZone('UTC');
        $d   = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', (string) $value, $utc)
            ?: DateTimeImmutable::createFromFormat('!Y-m-d', substr((string) $value, 0, 10), $utc);
        if (!$d) {
            return null;
        }
        $base = new DateTimeImmutable('1899-12-30', $utc);
        return ($d->getTimestamp() - $base->getTimestamp()) / 86400;
    }
}

if (!function_exists('xlsx_cell')) {
    /** Satu sel <c>. Gaya: 0 biasa, 1 judul kolom, 2 Rp, 3 tanggal, 4 tanggal+jam, 5 judul laporan, 6 tebal, 7 Rp tebal, 8 persen. */
    function xlsx_cell(string $ref, $value, string $type, bool $bold = false): string
    {
        if ($value === null || $value === '') {
            return '';
        }
        switch ($type) {
            case 'int':
                return is_numeric($value) ? '<c r="' . $ref . '"' . ($bold ? ' s="6"' : '') . '><v>' . (int) $value . '</v></c>' : '';
            case 'money':
                return is_numeric($value) ? '<c r="' . $ref . '" s="' . ($bold ? 7 : 2) . '"><v>' . round((float) $value, 2) . '</v></c>' : '';
            case 'date':
            case 'datetime':
                $serial = xlsx_serial($value);
                if ($serial === null) {
                    return '';
                }
                $v = rtrim(rtrim(sprintf('%.10F', $serial), '0'), '.');
                return '<c r="' . $ref . '" s="' . ($type === 'date' ? 3 : 4) . '"><v>' . $v . '</v></c>';
            case 'percent':
                // nilai 0-100 -> disimpan 0-1 dengan format persen
                return is_numeric($value) ? '<c r="' . $ref . '" s="8"><v>' . round((float) $value / 100, 6) . '</v></c>' : '';
            case 'header':
                return '<c r="' . $ref . '" s="1" t="inlineStr"><is><t>' . xlsx_esc((string) $value) . '</t></is></c>';
            case 'title':
                return '<c r="' . $ref . '" s="5" t="inlineStr"><is><t>' . xlsx_esc((string) $value) . '</t></is></c>';
            default:
                return '<c r="' . $ref . '"' . ($bold ? ' s="6"' : '') . ' t="inlineStr"><is><t xml:space="preserve">' . xlsx_esc((string) $value) . '</t></is></c>';
        }
    }
}

if (!function_exists('xlsx_sheet_xml')) {
    function xlsx_sheet_xml(array $sheet): string
    {
        $cols  = $sheet['columns'];
        $plain = !empty($sheet['plain']);   // true = tanpa filter & tanpa baris judul beku (mis. ringkasan)
        $rowsX = '';
        $r     = 1;

        // Judul laporan + baris info (opsional), lalu satu baris kosong
        $titles = [];
        if (!empty($sheet['title'])) {
            $titles[] = ['title', $sheet['title']];
        }
        foreach ($sheet['info'] ?? [] as $line) {
            $titles[] = ['text', $line];
        }
        foreach ($titles as [$type, $text]) {
            $rowsX .= '<row r="' . $r . '">' . xlsx_cell('A' . $r, $text, $type) . '</row>';
            $r++;
        }
        if ($titles) {
            $r++;
        }

        $headRow = $r;
        $rowsX .= '<row r="' . $r . '">';
        foreach ($cols as $i => $c) {
            $rowsX .= xlsx_cell(xlsx_col($i) . $r, $c['label'], 'header');
        }
        $rowsX .= '</row>';
        $r++;

        foreach ($sheet['rows'] as $row) {
            $rowsX .= '<row r="' . $r . '">';
            foreach ($cols as $i => $c) {
                $cell = $row[$i] ?? null;
                // Sel boleh menentukan jenisnya sendiri: ['v' => 250000, 't' => 'money']
                $rowsX .= is_array($cell)
                    ? xlsx_cell(xlsx_col($i) . $r, $cell['v'] ?? null, (string) ($cell['t'] ?? 'text'))
                    : xlsx_cell(xlsx_col($i) . $r, $cell, $c['type'] ?? 'text');
            }
            $rowsX .= '</row>';
            $r++;
        }
        $lastData = $r - 1;

        if (!empty($sheet['total_row'])) {
            $rowsX .= '<row r="' . $r . '">';
            foreach ($cols as $i => $c) {
                $type  = $c['type'] ?? 'text';
                $value = $sheet['total_row'][$i] ?? null;
                $rowsX .= xlsx_cell(xlsx_col($i) . $r, $value, in_array($type, ['money', 'int'], true) && is_numeric($value) ? $type : 'text', true);
            }
            $rowsX .= '</row>';
        }

        $colsX = '';
        foreach ($cols as $i => $c) {
            $colsX .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . (float) ($c['width'] ?? 14) . '" customWidth="1"/>';
        }
        $lastCol = xlsx_col(count($cols) - 1);

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . ($plain ? '<sheetViews><sheetView workbookViewId="0"/></sheetViews>'
                      : '<sheetViews><sheetView workbookViewId="0"><pane ySplit="' . $headRow . '" topLeftCell="A' . ($headRow + 1) . '" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>')
            . '<sheetFormatPr defaultRowHeight="15"/>'
            . '<cols>' . $colsX . '</cols>'
            . '<sheetData>' . $rowsX . '</sheetData>'
            . (!$plain && $lastData > $headRow ? '<autoFilter ref="A' . $headRow . ':' . $lastCol . $lastData . '"/>' : '')
            . '<pageMargins left="0.5" right="0.5" top="0.6" bottom="0.6" header="0.3" footer="0.3"/>'
            . '<pageSetup orientation="landscape" fitToWidth="1" fitToHeight="0"/>'
            . '</worksheet>';
    }
}

if (!function_exists('xlsx_build')) {
    /** Bangun file .xlsx dan kembalikan isinya (biner). Melempar RuntimeException bila gagal. */
    function xlsx_build(array $sheets): string
    {
        if (!xlsx_available()) {
            throw new RuntimeException('Ekstensi PHP zip tidak aktif.');
        }
        $tmp = tempnam(sys_get_temp_dir(), 'bcx');
        $zip = new ZipArchive();
        if ($tmp === false || $zip->open($tmp, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('File sementara untuk Excel tidak dapat dibuat.');
        }

        $sheetCt = $sheetRels = $sheetList = '';
        foreach (array_values($sheets) as $i => $sheet) {
            $n = $i + 1;
            // Nama sheet maks 31 karakter dan tanpa : \ / ? * [ ]
            $name = mb_substr((string) preg_replace('/[:\\\\\/?*\[\]]/', ' ', (string) $sheet['name']), 0, 31);
            $zip->addFromString('xl/worksheets/sheet' . $n . '.xml', xlsx_sheet_xml($sheet));
            $sheetCt   .= '<Override PartName="/xl/worksheets/sheet' . $n . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
            $sheetRels .= '<Relationship Id="rId' . $n . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $n . '.xml"/>';
            $sheetList .= '<sheet name="' . xlsx_esc($name) . '" sheetId="' . $n . '" r:id="rId' . $n . '"/>';
        }
        $stylesId = count($sheets) + 1;

        $zip->addFromString('[Content_Types].xml',
            '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '<Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/>'
            . $sheetCt . '</Types>');
        $zip->addFromString('_rels/.rels',
            '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/>'
            . '</Relationships>');
        $zip->addFromString('docProps/core.xml',
            '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">'
            . '<dc:title>Laporan Penjualan Bian\'s Cake</dc:title><dc:creator>Bian\'s Cake</dc:creator>'
            . '<dcterms:created xsi:type="dcterms:W3CDTF">' . gmdate('Y-m-d\TH:i:s\Z') . '</dcterms:created>'
            . '</cp:coreProperties>');
        $zip->addFromString('xl/workbook.xml',
            '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets>' . $sheetList . '</sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels',
            '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . $sheetRels
            . '<Relationship Id="rId' . $stylesId . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '</Relationships>');
        // Gaya: 0 biasa, 1 judul kolom, 2 Rp, 3 tanggal, 4 tanggal+jam, 5 judul laporan, 6 tebal, 7 Rp tebal, 8 persen
        $zip->addFromString('xl/styles.xml',
            '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<numFmts count="4">'
            . '<numFmt numFmtId="164" formatCode="&quot;Rp&quot;\ #,##0"/>'
            . '<numFmt numFmtId="165" formatCode="dd/mm/yyyy"/>'
            . '<numFmt numFmtId="166" formatCode="dd/mm/yyyy\ hh:mm"/>'
            . '<numFmt numFmtId="167" formatCode="0.0%"/>'
            . '</numFmts>'
            . '<fonts count="4">'
            . '<font><sz val="11"/><name val="Calibri"/><family val="2"/></font>'
            . '<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/><family val="2"/></font>'
            . '<font><b/><sz val="14"/><color rgb="FF8E1D49"/><name val="Calibri"/><family val="2"/></font>'
            . '<font><b/><sz val="11"/><name val="Calibri"/><family val="2"/></font>'
            . '</fonts>'
            . '<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFB0275C"/><bgColor indexed="64"/></patternFill></fill></fills>'
            . '<borders count="2"><border><left/><right/><top/><bottom/><diagonal/></border>'
            . '<border><left/><right/><top style="thin"><color rgb="FF3A2224"/></top><bottom/><diagonal/></border></borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="9">'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . '<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/>'
            . '<xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            . '<xf numFmtId="165" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            . '<xf numFmtId="166" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            . '<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            . '<xf numFmtId="0" fontId="3" fillId="0" borderId="1" xfId="0" applyFont="1" applyBorder="1"/>'
            . '<xf numFmtId="164" fontId="3" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyBorder="1"/>'
            . '<xf numFmtId="167" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            . '</cellXfs>'
            . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            . '</styleSheet>');

        $zip->close();
        $bytes = (string) file_get_contents($tmp);
        @unlink($tmp);

        return $bytes;
    }
}
