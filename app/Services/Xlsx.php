<?php

namespace App\Services;

use ZipArchive;

/** Minimal one-sheet .xlsx writer: bold header, real numbers, no extra package to install on shared hosting. */
class Xlsx
{
    public static function make(string $title, array $columns, iterable $rows): string
    {
        $xml = '';
        $n = 1;
        $row = function (array $cells, int $style) use (&$xml, &$n) {
            $xml .= "<row r=\"$n\">";
            foreach (array_values($cells) as $i => $v) {
                $ref = self::col($i).$n;
                if (is_int($v) || is_float($v)) {
                    $xml .= "<c r=\"$ref\" s=\"$style\"><v>$v</v></c>";
                } elseif ($v !== null && $v !== '') {
                    $t = htmlspecialchars(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', (string) $v), ENT_XML1 | ENT_QUOTES, 'UTF-8');
                    $xml .= "<c r=\"$ref\" s=\"$style\" t=\"inlineStr\"><is><t xml:space=\"preserve\">$t</t></is></c>";
                }
            }
            $xml .= '</row>';
            $n++;
        };
        $row($columns, 1);
        foreach ($rows as $r) {
            $row((array) $r, 0);
        }
        $cols = '';
        foreach ($columns as $i => $c) {
            $cols .= '<col min="'.($i + 1).'" max="'.($i + 1).'" width="'.max(14, mb_strlen($c) + 4).'" customWidth="1"/>';
        }
        $h = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
        $ns = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        $rel = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
        $name = htmlspecialchars(mb_substr(preg_replace('/[\[\]:*?\/\\\\]/', ' ', $title), 0, 31), ENT_XML1 | ENT_QUOTES);

        $file = tempnam(sys_get_temp_dir(), 'xlsx');
        $zip = new ZipArchive;
        $zip->open($file, ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', $h.'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>');
        $zip->addFromString('_rels/.rels', $h.'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="'.$rel.'/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', $h.'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="'.$rel.'/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="'.$rel.'/styles" Target="styles.xml"/></Relationships>');
        $zip->addFromString('xl/workbook.xml', $h."<workbook xmlns=\"$ns\" xmlns:r=\"$rel\"><sheets><sheet name=\"$name\" sheetId=\"1\" r:id=\"rId1\"/></sheets></workbook>");
        $zip->addFromString('xl/styles.xml', $h."<styleSheet xmlns=\"$ns\"><fonts count=\"2\"><font><sz val=\"11\"/><name val=\"Calibri\"/></font><font><b/><sz val=\"11\"/><name val=\"Calibri\"/></font></fonts><fills count=\"2\"><fill><patternFill patternType=\"none\"/></fill><fill><patternFill patternType=\"gray125\"/></fill></fills><borders count=\"1\"><border/></borders><cellStyleXfs count=\"1\"><xf/></cellStyleXfs><cellXfs count=\"2\"><xf fontId=\"0\"/><xf fontId=\"1\" applyFont=\"1\"/></cellXfs></styleSheet>");
        $zip->addFromString('xl/worksheets/sheet1.xml', $h."<worksheet xmlns=\"$ns\"><sheetViews><sheetView workbookViewId=\"0\"><pane ySplit=\"1\" topLeftCell=\"A2\" activePane=\"bottomLeft\" state=\"frozen\"/></sheetView></sheetViews><cols>$cols</cols><sheetData>$xml</sheetData></worksheet>");
        $zip->close();
        $bin = file_get_contents($file);
        unlink($file);

        return $bin;
    }

    private static function col(int $i): string
    {
        $s = '';
        for ($i++; $i > 0; $i = intdiv($i - 1, 26)) {
            $s = chr(65 + ($i - 1) % 26).$s;
        }

        return $s;
    }
}
