<?php

declare(strict_types=1);

namespace Descartes\Api\Services\Utilidades;

/**
 * Lector mínimo de libros .xlsx: devuelve el texto de cada celda de cada hoja.
 * No evalúa fórmulas (usa el último valor calculado que guarda Excel).
 */
final class XlsxReader
{
  private const NS_REL = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

  /**
   * @return array<string, list<array<int, string>>> Hoja => filas; cada fila es columna(0..) => texto.
   *         Las filas vacías no se devuelven y cada fila lleva su número de fila de Excel en la clave `-1`.
   */
  public function leer(string $ruta): array
  {
    $zip = new \ZipArchive();
    if ($zip->open($ruta) !== true) {
      throw new \InvalidArgumentException('El fichero no es un libro de Excel (.xlsx) válido');
    }
    try {
      $libro = $this->xml($zip, 'xl/workbook.xml');
      if ($libro === null) {
        throw new \InvalidArgumentException('El fichero no es un libro de Excel (.xlsx) válido');
      }
      $destinos = $this->relaciones($zip);
      $compartidas = $this->textosCompartidos($zip);

      $resultado = [];
      foreach ($libro->sheets->sheet ?? [] as $hoja) {
        $nombre = trim((string) $hoja['name']);
        $id = (string) $hoja->attributes(self::NS_REL)['id'];
        $objetivo = $destinos[$id] ?? null;
        if ($objetivo === null) {
          continue;
        }
        $xml = $this->xml($zip, $objetivo);
        if ($xml === null) {
          continue;
        }
        $resultado[$nombre] = $this->filas($xml, $compartidas);
      }

      return $resultado;
    } finally {
      $zip->close();
    }
  }

  /** @return array<string, string> rId => ruta dentro del zip */
  private function relaciones(\ZipArchive $zip): array
  {
    $xml = $this->xml($zip, 'xl/_rels/workbook.xml.rels');
    $out = [];
    foreach ($xml->Relationship ?? [] as $r) {
      $destino = (string) $r['Target'];
      $out[(string) $r['Id']] = str_starts_with($destino, '/') ? ltrim($destino, '/') : 'xl/' . $destino;
    }

    return $out;
  }

  /** @return list<string> */
  private function textosCompartidos(\ZipArchive $zip): array
  {
    $xml = $this->xml($zip, 'xl/sharedStrings.xml');
    if ($xml === null) {
      return [];
    }
    $out = [];
    foreach ($xml->si as $si) {
      $out[] = $this->textoRico($si);
    }

    return $out;
  }

  /** Texto de un <si>/<is>: puede ser <t> o varios <r><t>. */
  private function textoRico(\SimpleXMLElement $nodo): string
  {
    if (isset($nodo->t)) {
      return (string) $nodo->t;
    }
    $s = '';
    foreach ($nodo->r ?? [] as $r) {
      $s .= (string) $r->t;
    }

    return $s;
  }

  /**
   * @param list<string> $compartidas
   * @return list<array<int, string>>
   */
  private function filas(\SimpleXMLElement $hoja, array $compartidas): array
  {
    $filas = [];
    foreach ($hoja->sheetData->row ?? [] as $fila) {
      $celdas = [-1 => (string) (int) $fila['r']];
      $hayDatos = false;
      $siguiente = 0;
      foreach ($fila->c as $c) {
        $ref = (string) $c['r'];
        $col = $ref !== '' ? self::indiceColumna($ref) : $siguiente;
        $siguiente = $col + 1;
        $valor = $this->valorCelda($c, $compartidas);
        if ($valor === '') {
          continue;
        }
        $celdas[$col] = $valor;
        $hayDatos = true;
      }
      if ($hayDatos) {
        $filas[] = $celdas;
      }
    }

    return $filas;
  }

  /** @param list<string> $compartidas */
  private function valorCelda(\SimpleXMLElement $c, array $compartidas): string
  {
    $tipo = (string) $c['t'];
    if ($tipo === 'inlineStr') {
      return trim($this->textoRico($c->is));
    }
    $v = (string) $c->v;
    if ($tipo === 's') {
      return trim($compartidas[(int) $v] ?? '');
    }
    if ($tipo === 'b') {
      return $v === '1' ? 'SI' : 'NO';
    }
    if ($tipo === 'str' || $tipo === 'e') {
      return $tipo === 'e' ? '' : trim($v);
    }
    // Número: 12.50 llega como «12.5»; los flotantes largos se redondean.
    if ($v !== '' && is_numeric($v) && (str_contains($v, '.') || stripos($v, 'e') !== false)) {
      return rtrim(rtrim(sprintf('%.8F', (float) $v), '0'), '.');
    }

    return trim($v);
  }

  /** «AB12» → 27. */
  private static function indiceColumna(string $ref): int
  {
    $n = 0;
    foreach (str_split(strtoupper($ref)) as $ch) {
      if ($ch < 'A' || $ch > 'Z') {
        break;
      }
      $n = $n * 26 + (ord($ch) - 64);
    }

    return max(0, $n - 1);
  }

  private function xml(\ZipArchive $zip, string $nombre): ?\SimpleXMLElement
  {
    $contenido = $zip->getFromName($nombre);
    if ($contenido === false) {
      return null;
    }
    $anterior = libxml_use_internal_errors(true);
    $xml = simplexml_load_string($contenido, \SimpleXMLElement::class, LIBXML_NONET);
    libxml_use_internal_errors($anterior);

    return $xml === false ? null : $xml;
  }
}
