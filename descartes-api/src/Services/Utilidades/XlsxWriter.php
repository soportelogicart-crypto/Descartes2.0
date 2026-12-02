<?php

declare(strict_types=1);

namespace Descartes\Api\Services\Utilidades;

/**
 * Escritor mínimo de libros .xlsx (varias hojas, cabecera en negrita, filtro y fila fija).
 * Sin dependencias: un .xlsx es un zip de XML. Los textos se guardan como cadenas en línea para
 * que Excel no convierta códigos como «001» en números.
 */
final class XlsxWriter
{
  /** @var list<array{nombre: string, cabeceras: list<string>, filas: list<list<mixed>>, anchos: list<float>, informativas: list<int>}> */
  private array $hojas = [];

  /**
   * @param list<string> $cabeceras
   * @param list<list<mixed>> $filas Valores string/int/float/bool/null.
   * @param list<float> $anchos Ancho de cada columna en caracteres (opcional).
   * @param list<int> $informativas Índices de columnas solo informativas (cabecera gris).
   */
  public function anadirHoja(string $nombre, array $cabeceras, array $filas, array $anchos = [], array $informativas = []): void
  {
    $nombre = preg_replace('/[\\\\\/\?\*\[\]:]/', ' ', $nombre) ?? $nombre;
    $this->hojas[] = [
      'nombre' => mb_substr(trim($nombre) !== '' ? trim($nombre) : 'Hoja', 0, 31),
      'cabeceras' => array_values($cabeceras),
      'filas' => array_values($filas),
      'anchos' => array_values($anchos),
      'informativas' => array_values($informativas),
    ];
  }

  /** Escribe el libro en $ruta. */
  public function guardar(string $ruta): void
  {
    if ($this->hojas === []) {
      throw new \LogicException('El libro no tiene hojas');
    }
    $zip = new \ZipArchive();
    if ($zip->open($ruta, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
      throw new \RuntimeException('No se pudo crear el fichero Excel');
    }

    $tipos = '';
    $libro = '';
    $rels = '';
    foreach ($this->hojas as $i => $h) {
      $n = $i + 1;
      $tipos .= '<Override PartName="/xl/worksheets/sheet' . $n . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
      $libro .= '<sheet name="' . $this->esc($h['nombre']) . '" sheetId="' . $n . '" r:id="rId' . $n . '"/>';
      $rels .= '<Relationship Id="rId' . $n . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $n . '.xml"/>';
      $zip->addFromString('xl/worksheets/sheet' . $n . '.xml', $this->xmlHoja($h));
    }
    $rels .= '<Relationship Id="rId' . (count($this->hojas) + 1) . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';

    $zip->addFromString(
      '[Content_Types].xml',
      '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
      . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
      . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
      . '<Default Extension="xml" ContentType="application/xml"/>'
      . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
      . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
      . $tipos
      . '</Types>'
    );
    $zip->addFromString(
      '_rels/.rels',
      '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
      . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
      . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
      . '</Relationships>'
    );
    $zip->addFromString(
      'xl/workbook.xml',
      '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
      . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
      . '<sheets>' . $libro . '</sheets></workbook>'
    );
    $zip->addFromString(
      'xl/_rels/workbook.xml.rels',
      '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
      . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . $rels . '</Relationships>'
    );
    $zip->addFromString('xl/styles.xml', $this->xmlEstilos());
    $zip->close();
  }

  /** @param array{nombre: string, cabeceras: list<string>, filas: list<list<mixed>>, anchos: list<float>, informativas: list<int>} $h */
  private function xmlHoja(array $h): string
  {
    $columnas = count($h['cabeceras']);
    $ultima = self::columna($columnas - 1);
    $filas = count($h['filas']) + 1;

    $cols = '';
    foreach ($h['cabeceras'] as $c => $titulo) {
      $ancho = $h['anchos'][$c] ?? max(10.0, min(40.0, mb_strlen($titulo) + 4.0));
      $cols .= '<col min="' . ($c + 1) . '" max="' . ($c + 1) . '" width="' . $ancho . '" customWidth="1"/>';
    }

    $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
      . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
      . '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
      . '<cols>' . $cols . '</cols><sheetData>';

    $xml .= '<row r="1">';
    foreach ($h['cabeceras'] as $c => $titulo) {
      $estilo = in_array($c, $h['informativas'], true) ? 2 : 1;
      $xml .= $this->celdaTexto(self::columna($c) . '1', $titulo, $estilo);
    }
    $xml .= '</row>';

    foreach ($h['filas'] as $f => $fila) {
      $r = $f + 2;
      $xml .= '<row r="' . $r . '">';
      for ($c = 0; $c < $columnas; $c++) {
        $ref = self::columna($c) . $r;
        $v = $fila[$c] ?? null;
        if ($v === null || $v === '') {
          continue;
        }
        if (is_bool($v)) {
          $xml .= $this->celdaTexto($ref, $v ? 'SI' : 'NO', 0);
        } elseif (is_int($v) || is_float($v)) {
          $xml .= '<c r="' . $ref . '"><v>' . (is_float($v) ? rtrim(rtrim(sprintf('%.10F', $v), '0'), '.') : $v) . '</v></c>';
        } else {
          $xml .= $this->celdaTexto($ref, (string) $v, 0);
        }
      }
      $xml .= '</row>';
    }

    return $xml . '</sheetData><autoFilter ref="A1:' . $ultima . $filas . '"/></worksheet>';
  }

  private function celdaTexto(string $ref, string $texto, int $estilo): string
  {
    return '<c r="' . $ref . '" t="inlineStr"' . ($estilo > 0 ? ' s="' . $estilo . '"' : '') . '><is><t xml:space="preserve">'
      . $this->esc($texto) . '</t></is></c>';
  }

  private function xmlEstilos(): string
  {
    return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
      . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
      . '<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
      . '<fills count="4"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
      . '<fill><patternFill patternType="solid"><fgColor rgb="FFDBEAFE"/><bgColor indexed="64"/></patternFill></fill>'
      . '<fill><patternFill patternType="solid"><fgColor rgb="FFE5E7EB"/><bgColor indexed="64"/></patternFill></fill></fills>'
      . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
      . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
      . '<cellXfs count="3">'
      . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
      . '<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/>'
      . '<xf numFmtId="0" fontId="1" fillId="3" borderId="0" xfId="0" applyFont="1" applyFill="1"/>'
      . '</cellXfs></styleSheet>';
  }

  private function esc(string $s): string
  {
    // Fuera caracteres de control no válidos en XML 1.0.
    $s = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $s) ?? $s;

    return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
  }

  /** 0 → A, 25 → Z, 26 → AA. */
  public static function columna(int $indice): string
  {
    $s = '';
    for ($n = $indice + 1; $n > 0; $n = intdiv($n - 1, 26)) {
      $s = chr(65 + ($n - 1) % 26) . $s;
    }

    return $s;
  }
}
