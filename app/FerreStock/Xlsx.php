<?php

namespace App\FerreStock;

use RuntimeException;
use ZipArchive;

/** Libro de Excel de una sola hoja, armado con ZipArchive para no sumar dependencias. */
class Xlsx
{
    private const PARTS = [
        '[Content_Types].xml' => '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>',
        '_rels/.rels' => '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
        'xl/workbook.xml' => '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Reporte" sheetId="1" r:id="rId1"/></sheets></workbook>',
        'xl/_rels/workbook.xml.rels' => '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>',
    ];

    /**
     * Escribe el libro en un archivo temporal y devuelve su ruta. Quien llama lo borra.
     *
     * @param  iterable<array<int, int|float|string|null>>  $rows
     */
    public static function write(iterable $rows): string
    {
        $xml = '';
        foreach ($rows as $row) {
            $xml .= '<row>'.implode('', array_map(self::cell(...), $row)).'</row>';
        }

        // No usa la carpeta temporal del sistema: con artisan serve en Windows puede no ser escribible.
        $path = tempnam(storage_path('framework/cache'), 'xlsx');
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('No se pudo crear el archivo de Excel.');
        }
        foreach (self::PARTS as $name => $content) {
            $zip->addFromString($name, $content);
        }
        $zip->addFromString('xl/worksheets/sheet1.xml', '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><cols><col min="1" max="8" width="20" customWidth="1"/></cols><sheetData>'.$xml.'</sheetData></worksheet>');
        $zip->close();

        return $path;
    }

    /** Los números van como número para poder sumarlos; el texto nunca se interpreta como fórmula. */
    private static function cell(int|float|string|null $value): string
    {
        $text = (string) $value;
        // Un código como 007 o uno de muchos dígitos se queda como texto para no alterarlo.
        if (strlen($text) <= 15 && preg_match('/^-?(?:0|[1-9]\d*)(?:\.\d+)?$/D', $text)) {
            return "<c><v>$text</v></c>";
        }
        $safe = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $text) ?? '';

        return '<c t="inlineStr"><is><t xml:space="preserve">'.htmlspecialchars($safe, ENT_XML1).'</t></is></c>';
    }
}
