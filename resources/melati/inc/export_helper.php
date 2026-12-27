<?php
// Helper ekspor CSV (UTF-8 BOM) dan XLSX asli (OOXML via ZipArchive) tanpa dependency eksternal.

function export_csv(string $filename, array $rows): never {
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9_.-]/', '_', $filename) . '"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    foreach ($rows as $row) fputcsv($out, $row);
    fclose($out);
    exit;
}

function xlsx_col_letter(int $idx): string {
    $s = '';
    while ($idx >= 0) {
        $s = chr(65 + ($idx % 26)) . $s;
        $idx = intdiv($idx, 26) - 1;
    }
    return $s;
}

function xlsx_xml_esc(string $v): string {
    $v = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $v) ?? '';
    return htmlspecialchars($v, ENT_XML1 | ENT_QUOTES, 'UTF-8');
}

/**
 * Ekspor workbook Excel (.xlsx) dengan dukungan multi-sheet.
 * Format $sheets: ['Nama Sheet' => [ ['Header1', 'Header2'], ['val1', 123], ... ], ...]
 */
function export_xlsx(string $filename, array $sheets): never {
    if (!class_exists('ZipArchive')) {
        $first = reset($sheets) ?: [];
        export_csv(preg_replace('/\.xlsx$/i', '.csv', $filename), $first);
    }

    $tmp = tempnam(sys_get_temp_dir(), 'msx_');
    $zip = new ZipArchive();
    if ($zip->open($tmp, ZipArchive::OVERWRITE | ZipArchive::CREATE) !== true) {
        http_response_code(500);
        exit('Gagal membuat file XLSX.');
    }

    $sheetList = [];
    $i = 1;
    foreach ($sheets as $title => $rows) {
        $cleanTitle = mb_substr(preg_replace('/[\\\\\/\?\*\[\]:]/', ' ', (string)$title), 0, 31) ?: "Sheet$i";
        $sheetList[] = ['id' => $i, 'title' => $cleanTitle, 'rows' => $rows];
        $i++;
    }

    // [Content_Types].xml
    $ct = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
        . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
        . '<Default Extension="xml" ContentType="application/xml"/>'
        . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
        . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>';
    foreach ($sheetList as $sh) {
        $ct .= '<Override PartName="/xl/worksheets/sheet' . $sh['id'] . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
    }
    $ct .= '</Types>';
    $zip->addFromString('[Content_Types].xml', $ct);

    // _rels/.rels
    $zip->addFromString('_rels/.rels',
        '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
        . '</Relationships>'
    );

    // xl/workbook.xml & xl/_rels/workbook.xml.rels
    $wb = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>';
    $wbr = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
         . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';
    foreach ($sheetList as $sh) {
        $rid = 'rId' . $sh['id'];
        $wb  .= '<sheet name="' . xlsx_xml_esc($sh['title']) . '" sheetId="' . $sh['id'] . '" r:id="' . $rid . '"/>';
        $wbr .= '<Relationship Id="' . $rid . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $sh['id'] . '.xml"/>';
    }
    $wbr .= '<Relationship Id="rId' . (count($sheetList) + 1) . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';
    $wb .= '</sheets></workbook>';
    $wbr .= '</Relationships>';
    $zip->addFromString('xl/workbook.xml', $wb);
    $zip->addFromString('xl/_rels/workbook.xml.rels', $wbr);

    // xl/styles.xml (style 0 = normal, style 1 = bold header + soft cream fill)
    $styles = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<fonts count="2">'
        . '<font><sz val="10"/><name val="Calibri"/></font>'
        . '<font><b/><sz val="10"/><color rgb="FF2D1B12"/><name val="Calibri"/></font>'
        . '</fonts>'
        . '<fills count="3">'
        . '<fill><patternFill patternType="none"/></fill>'
        . '<fill><patternFill patternType="gray125"/></fill>'
        . '<fill><patternFill patternType="solid"><fgColor rgb="FFF4ECE2"/></patternFill></fill>'
        . '</fills>'
        . '<borders count="2">'
        . '<border><left/><right/><top/><bottom/><diagonal/></border>'
        . '<border><left style="thin"><color rgb="FFD6C7B4"/></left><right style="thin"><color rgb="FFD6C7B4"/></right><top style="thin"><color rgb="FFD6C7B4"/></top><bottom style="thin"><color rgb="FFD6C7B4"/></bottom><diagonal/></border>'
        . '</borders>'
        . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
        . '<cellXfs count="2">'
        . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
        . '<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"/>'
        . '</cellXfs>'
        . '</styleSheet>';
    $zip->addFromString('xl/styles.xml', $styles);

    // Sheets
    foreach ($sheetList as $sh) {
        $rows = $sh['rows'];
        $widths = [];
        $body = '';
        $rNum = 1;
        foreach ($rows as $row) {
            $body .= '<row r="' . $rNum . '">';
            $cIdx = 0;
            $isHeader = ($rNum === 1 && count($row) > 1);
            foreach (array_values($row) as $val) {
                $ref = xlsx_col_letter($cIdx) . $rNum;
                $sAttr = $isHeader ? ' s="1"' : '';
                if (is_int($val) || is_float($val)) {
                    $len = strlen((string)$val);
                    $body .= '<c r="' . $ref . '"' . $sAttr . '><v>' . $val . '</v></c>';
                } else {
                    $sv = (string)$val;
                    $len = mb_strlen($sv);
                    $body .= '<c r="' . $ref . '" t="inlineStr"' . $sAttr . '><is><t xml:space="preserve">' . xlsx_xml_esc($sv) . '</t></is></c>';
                }
                $widths[$cIdx] = max($widths[$cIdx] ?? 10, min(55, $len + 4));
                $cIdx++;
            }
            $body .= '</row>';
            $rNum++;
        }
        $colsXml = '';
        if ($widths) {
            $colsXml = '<cols>';
            foreach ($widths as $ci => $w) {
                $col1 = $ci + 1;
                $colsXml .= '<col min="' . $col1 . '" max="' . $col1 . '" width="' . $w . '" customWidth="1"/>';
            }
            $colsXml .= '</cols>';
        }
        $ws = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . $colsXml . '<sheetData>' . $body . '</sheetData></worksheet>';
        $zip->addFromString('xl/worksheets/sheet' . $sh['id'] . '.xml', $ws);
    }

    $zip->close();
    $safeName = preg_replace('/[^A-Za-z0-9_.-]/', '_', $filename);
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $safeName . '"');
    header('Content-Length: ' . filesize($tmp));
    readfile($tmp);
    unlink($tmp);
    exit;
}
