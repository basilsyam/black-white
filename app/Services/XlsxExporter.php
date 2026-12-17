<?php

namespace App\Services;

use RuntimeException;
use ZipArchive;

class XlsxExporter
{
    /**
     * Neutralize spreadsheet formula injection while preserving legitimate negative numbers.
     */
    public static function sanitizeText(mixed $value): string
    {
        $str = (string) ($value ?? '');
        if ($str === '') {
            return '';
        }

        // Strip leading control characters (0x00-0x1F)
        $trimmed = ltrim($str, "\x00..\x1F\x20\t\r\n");
        if ($trimmed !== '' && in_array($trimmed[0], ['=', '+', '-', '@'], true)) {
            return "'".$str;
        }

        return $str;
    }

    /**
     * Generate a genuine multi-sheet OOXML .xlsx file and return its temporary path.
     *
     * @param  array<int, array{title: string, headers: array<int, string>, rows: array<int, array<int, array{type: string, value: mixed}>>}>  $sheets
     */
    public function generate(array $sheets, bool $rightToLeft = false): string
    {
        $tmpPath = tempnam(sys_get_temp_dir(), 'bw_xlsx_');
        if ($tmpPath === false) {
            throw new RuntimeException('Unable to allocate temporary XLSX file.');
        }

        $zip = new ZipArchive;
        if ($zip->open($tmpPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Unable to open ZIP archive for XLSX export.');
        }

        $zip->addFromString('[Content_Types].xml', $this->contentTypesXml(count($sheets)));
        $zip->addFromString('_rels/.rels', $this->rootRelsXml());
        $zip->addFromString('xl/_rels/workbook.xml.rels', $this->workbookRelsXml(count($sheets)));
        $zip->addFromString('xl/workbook.xml', $this->workbookXml($sheets));
        $zip->addFromString('xl/styles.xml', $this->stylesXml());

        foreach (array_values($sheets) as $idx => $sheet) {
            $sheetNum = $idx + 1;
            $zip->addFromString("xl/worksheets/sheet{$sheetNum}.xml", $this->worksheetXml($sheet, $rightToLeft));
        }

        $zip->close();

        return $tmpPath;
    }

    private function contentTypesXml(int $sheetCount): string
    {
        $overrides = '';
        for ($i = 1; $i <= $sheetCount; $i++) {
            $overrides .= '<Override PartName="/xl/worksheets/sheet'.$i.'.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .$overrides
            .'</Types>';
    }

    private function rootRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>';
    }

    private function workbookRelsXml(int $sheetCount): string
    {
        $rels = '';
        for ($i = 1; $i <= $sheetCount; $i++) {
            $rels .= '<Relationship Id="rId'.$i.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet'.$i.'.xml"/>';
        }
        $styleId = $sheetCount + 1;
        $rels .= '<Relationship Id="rId'.$styleId.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .$rels
            .'</Relationships>';
    }

    private function workbookXml(array $sheets): string
    {
        $sheetNodes = '';
        foreach (array_values($sheets) as $idx => $sheet) {
            $sheetNum = $idx + 1;
            $safeTitle = htmlspecialchars(mb_substr(preg_replace('/[\\\\\\/\\?\\*\\[\\]:]/', ' ', $sheet['title']) ?? 'Sheet', 0, 31), ENT_XML1);
            $sheetNodes .= '<sheet name="'.$safeTitle.'" sheetId="'.$sheetNum.'" r:id="rId'.$sheetNum.'"/>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets>'.$sheetNodes.'</sheets>'
            .'</workbook>';
    }

    private function stylesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
            .'<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
            .'<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="3">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            .'<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            .'<xf numFmtId="2" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            .'</cellXfs>'
            .'</styleSheet>';
    }

    private function worksheetXml(array $sheet, bool $rightToLeft): string
    {
        $rtlAttr = $rightToLeft ? ' rightToLeft="1"' : '';
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<sheetViews><sheetView workbookViewId="0"'.$rtlAttr.'>'
            .'<pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/>'
            .'</sheetView></sheetViews>'
            .'<sheetData>';

        // Header row (row 1)
        $xml .= '<row r="1">';
        foreach (array_values($sheet['headers']) as $colIdx => $header) {
            $ref = $this->colLetter($colIdx).'1';
            $text = htmlspecialchars(self::sanitizeText($header), ENT_XML1);
            $xml .= '<c r="'.$ref.'" t="inlineStr" s="1"><is><t>'.$text.'</t></is></c>';
        }
        $xml .= '</row>';

        // Data rows
        foreach (array_values($sheet['rows']) as $rowIdx => $row) {
            $rowNum = $rowIdx + 2;
            $xml .= '<row r="'.$rowNum.'">';
            foreach (array_values($row) as $colIdx => $cell) {
                $ref = $this->colLetter($colIdx).$rowNum;
                if (($cell['type'] ?? 'text') === 'number' && is_numeric($cell['value'])) {
                    $xml .= '<c r="'.$ref.'" t="n" s="2"><v>'.$cell['value'].'</v></c>';
                } else {
                    $text = htmlspecialchars(self::sanitizeText($cell['value'] ?? ''), ENT_XML1);
                    $xml .= '<c r="'.$ref.'" t="inlineStr"><is><t>'.$text.'</t></is></c>';
                }
            }
            $xml .= '</row>';
        }

        $xml .= '</sheetData></worksheet>';

        return $xml;
    }

    private function colLetter(int $index): string
    {
        $letter = '';
        while ($index >= 0) {
            $letter = chr(65 + ($index % 26)).$letter;
            $index = intdiv($index, 26) - 1;
        }

        return $letter;
    }
}
