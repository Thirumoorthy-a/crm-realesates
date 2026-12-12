<?php

namespace App\Services;

use RuntimeException;
use ZipArchive;

class XlsxWriter
{
    public function write(iterable $rows): string
    {
        $sheet = tempnam(sys_get_temp_dir(), 'crm-sheet-');
        $archive = tempnam(sys_get_temp_dir(), 'crm-xlsx-');
        if ($sheet === false || $archive === false) {
            throw new RuntimeException('Could not create export files.');
        }
        $stream = fopen($sheet, 'wb');
        try {
            fwrite($stream, '<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>');
            $rowNumber = 0;
            foreach ($rows as $row) {
                $rowNumber++;
                fwrite($stream, '<row r="'.$rowNumber.'">');
                foreach (array_values($row) as $column => $cell) {
                    $letters = '';
                    for ($position = $column + 1; $position > 0; $position = intdiv($position - 1, 26)) {
                        $letters = chr(65 + ($position - 1) % 26).$letters;
                    }
                    $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', (string) $cell);
                    // Inline strings prevent spreadsheet-formula execution for all user values.
                    fwrite($stream, '<c r="'.$letters.$rowNumber.'" t="inlineStr"><is><t xml:space="preserve">'.htmlspecialchars($value, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</t></is></c>');
                }
                fwrite($stream, '</row>');
            }
            fwrite($stream, '</sheetData></worksheet>');
            fclose($stream);
            $stream = null;
            $zip = new ZipArchive;
            if ($zip->open($archive, ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Could not open Excel archive.');
            }
            $zip->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>');
            $zip->addFromString('_rels/.rels', '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
            $zip->addFromString('xl/workbook.xml', '<?xml version="1.0"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Leads" sheetId="1" r:id="rId1"/></sheets></workbook>');
            $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>');
            $zip->addFile($sheet, 'xl/worksheets/sheet1.xml');
            if (! $zip->close()) {
                throw new RuntimeException('Could not finalize Excel archive.');
            }

            return $archive;
        } catch (\Throwable $exception) {
            @unlink($archive);
            throw $exception;
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
            @unlink($sheet);
        }
    }
}
