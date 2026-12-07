<?php
/** Simple XLSX exporter (no external deps). */
function xlsx_col_letter(int $n): string {
    $s = '';
    while ($n > 0) { $n--; $s = chr(65 + ($n % 26)) . $s; $n = intdiv($n, 26); }
    return $s;
}
function xlsx_xml_escape(string $v): string {
    return htmlspecialchars($v, ENT_XML1 | ENT_COMPAT, 'UTF-8');
}
function xlsx_build(array $headers, array $rows, string $title, array $meta = [], array $numericCols = []): string {
    // $numericCols: 1-based column indexes that should be numeric
    $allRows = [];
    $allRows[] = [$title];
    $allRows[] = ['Tanggal ekspor: ' . date('d-m-Y H:i')];
    foreach ($meta as $m) { $allRows[] = [$m]; }
    $allRows[] = [];
    $headerRowIndex = count($allRows) + 1; // 1-based in sheet
    $allRows[] = $headers;
    foreach ($rows as $r) { $allRows[] = array_values($r); }

    $maxCol = max(1, count($headers));
    $maxRow = count($allRows);
    // compute widths
    $widths = array_fill(1, $maxCol, 10);
    foreach ($allRows as $ri => $r) {
        foreach ($r as $ci => $val) {
            $c = $ci + 1;
            $len = mb_strlen((string)$val, 'UTF-8');
            if ($c <= $maxCol) $widths[$c] = max($widths[$c], min(60, $len + 2));
        }
    }
    // ensure header widths
    foreach ($headers as $ci => $h) { $widths[$ci+1] = max($widths[$ci+1], min(60, mb_strlen((string)$h,'UTF-8') + 4)); }

    $sheetRows = '';
    foreach ($allRows as $ri => $r) {
        $rowNum = $ri + 1;
        $sheetRows .= '<row r="' . $rowNum . '">';
        $cellCount = max(count($r), ($rowNum === $headerRowIndex ? $maxCol : 0));
        for ($ci = 0; $ci < $cellCount; $ci++) {
            $val = isset($r[$ci]) ? (string)$r[$ci] : '';
            if ($val === '' && $ci >= count($r)) continue;
            $col = xlsx_col_letter($ci + 1);
            $ref = $col . $rowNum;
            $isHeader = ($rowNum === $headerRowIndex);
            $isNumeric = (!$isHeader && $rowNum > $headerRowIndex && in_array($ci + 1, $numericCols, true) && $val !== '' && is_numeric($val));
            $style = 0;
            if ($rowNum === 1) $style = 2; // title
            elseif ($isHeader) $style = 1; // header
            elseif ($isNumeric) $style = 3;
            if ($isNumeric) {
                $sheetRows .= '<c r="' . $ref . '" s="' . $style . '"><v>' . xlsx_xml_escape($val) . '</v></c>';
            } else {
                // use inlineStr to avoid shared strings complexity
                $sheetRows .= '<c r="' . $ref . '" t="inlineStr" s="' . $style . '"><is><t xml:space="preserve">' . xlsx_xml_escape($val) . '</t></is></c>';
            }
        }
        $sheetRows .= '</row>';
    }

    $colsXml = '<cols>';
    foreach ($widths as $i => $w) { $colsXml .= '<col min="'.$i.'" max="'.$i.'" width="'.number_format($w,2,'.','').'" customWidth="1"/>'; }
    $colsXml .= '</cols>';

    $lastCol = xlsx_col_letter($maxCol);
    $autoFilter = '';
    // auto filter on header row to last data row
    $lastDataRow = $maxRow;
    if ($lastDataRow >= $headerRowIndex) {
        $autoFilter = '<autoFilter ref="A' . $headerRowIndex . ':' . $lastCol . $lastDataRow . '"/>';
    }
    // freeze below header
    $freeze = '<sheetViews><sheetView workbookViewId="0"><pane ySplit="' . $headerRowIndex . '" topLeftCell="A' . ($headerRowIndex + 1) . '" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>';

    $sheetXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"'
        . ' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
        . $freeze
        . '<sheetFormatPr defaultRowHeight="15"/>'
        . $colsXml
        . '<sheetData>' . $sheetRows . '</sheetData>'
        . $autoFilter
        . '</worksheet>';

    $stylesXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<fonts count="3">'
        . '<font><sz val="11"/><name val="Calibri"/><family val="2"/></font>'
        . '<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/><family val="2"/></font>'
        . '<font><b/><sz val="13"/><name val="Calibri"/><family val="2"/></font>'
        . '</fonts>'
        . '<fills count="4">'
        . '<fill><patternFill patternType="none"/></fill>'
        . '<fill><patternFill patternType="gray125"/></fill>'
        . '<fill><patternFill patternType="solid"><fgColor rgb="FF1F4E79"/><bgColor indexed="64"/></patternFill></fill>'
        . '<fill><patternFill patternType="solid"><fgColor rgbFFDDEBF7"/><bgColor indexed="64"/></patternFill></fill>'
        . '</fills>'
        . '<borders count="2">'
        . '<border><left/><right/><top/><bottom/><diagonal/></border>'
        . '<border><left style="thin"><color auto="1"/></left><right style="thin"><color auto="1"/></right><top style="thin"><color auto="1"/></top><bottom style="thin"><color auto="1"/></bottom><diagonal/></border>'
        . '</borders>'
        . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
        . '<cellXfs count="4">'
        . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1"/>' // 0 normal
        . '<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="center" wrapText="1"/></xf>' // 1 header
        . '<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1"/>' // 2 title
        . '<xf numFmtId="2" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1"/>' // 3 numeric
        . '</cellXfs>'
        . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
        . '</styleSheet>';

    $workbookXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
        . '<sheets><sheet name="Data" sheetId="1" r:id="rId1"/></sheets></workbook>';
    $wbRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
        . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
        . '</Relationships>';
    $contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
        . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
        . '<Default Extension="xml" ContentType="application/xml"/>'
        . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
        . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
        . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
        . '</Types>';
    $rels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
        . '</Relationships>';

    $tmp = tempnam(sys_get_temp_dir(), 'xlsx_');
    $zip = new ZipArchive();
    $zip->open($tmp, ZipArchive::OVERWRITE);
    $zip->addFromString('[Content_Types].xml', $contentTypes);
    $zip->addFromString('_rels/.rels', $rels);
    $zip->addFromString('xl/workbook.xml', $workbookXml);
    $zip->addFromString('xl/_rels/workbook.xml.rels', $wbRels);
    $zip->addFromString('xl/styles.xml', $stylesXml);
    $zip->addFromString('xl/worksheets/sheet1.xml', $sheetXml);
    $zip->close();
    $data = file_get_contents($tmp);
    @unlink($tmp);
    return $data !== false ? $data : '';
}

function xlsx_download(string $filename, array $headers, array $rows, string $title, array $meta = [], array $numericCols = []): void {
    $data = xlsx_build($headers, $rows, $title, $meta, $numericCols);
    while (ob_get_level() > 0) { ob_end_clean(); }
    if ($data === '' || !class_exists('ZipArchive')) {
        // fallback to csv if ZipArchive unavailable
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . preg_replace('/\.xlsx$/i', '.csv', $filename) . '"');
        $out = fopen('php://output', 'w');
        fputcsv($out, [$title]);
        fputcsv($out, ['Tanggal ekspor: ' . date('d-m-Y H:i')]);
        foreach ($meta as $m) fputcsv($out, [$m]);
        fputcsv($out, []);
        fputcsv($out, $headers);
        foreach ($rows as $r) fputcsv($out, array_values($r));
        fclose($out);
        exit;
    }
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . strlen($data));
    header('Cache-Control: max-age=0, no-store');
    header('Pragma: public');
    echo $data;
    exit;
}

