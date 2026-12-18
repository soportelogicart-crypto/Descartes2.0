<?php

declare(strict_types=1);

namespace Descartes\Api\Services\Compras;

use Descartes\Api\Support\HttpJsonClient;

/**
 * Interpreta fotos o páginas escaneadas de albaranes de compra con OpenAI Vision.
 * Misma clave OPENAI_API_KEY que el OCR de inventario.
 */
final class AlbaranCompraOcrService
{
  private AlbaranCompraImportService $import;

  public function __construct(AlbaranCompraImportService $import)
  {
    $this->import = $import;
  }

  /**
   * @param array<string, mixed> $body proveedor, empresa, almacen, paginas[] (data URLs), suAlbaranHint?
   * @return array<string, mixed>
   */
  public function previewDesdePaginas(array $body): array
  {
    @set_time_limit(180);
    @ini_set('memory_limit', '256M');

    $apiKey = trim((string) ($_ENV['OPENAI_API_KEY'] ?? getenv('OPENAI_API_KEY') ?: ''));
    if ($apiKey === '') {
      throw new \InvalidArgumentException(
        'Falta configurar OPENAI_API_KEY en descartes-api/.env para leer albaranes escaneados.'
      );
    }

    $proveedor = trim((string) ($body['proveedor'] ?? ''));
    if ($proveedor === '') {
      throw new \InvalidArgumentException('Indique el proveedor');
    }

    $modelo = trim((string) ($_ENV['OPENAI_VISION_MODEL'] ?? getenv('OPENAI_VISION_MODEL') ?: 'gpt-4o'));
    $paginas = $body['paginas'] ?? null;
    if (!is_array($paginas) || $paginas === []) {
      throw new \InvalidArgumentException('Adjunte al menos una foto o página del albarán.');
    }
    if (count($paginas) > 10) {
      throw new \InvalidArgumentException('Se admiten como máximo 10 páginas por interpretación.');
    }

    $filas = [];
    $suAlbaran = trim((string) ($body['suAlbaranHint'] ?? '')) ?: null;
    $avisosOcr = [];

    foreach (array_values($paginas) as $idx => $dataUrl) {
      if (!is_string($dataUrl) || !preg_match('#^data:image/(jpeg|jpg|png|webp);base64,[A-Za-z0-9+/=\s]+$#i', $dataUrl)) {
        throw new \InvalidArgumentException('La página ' . ($idx + 1) . ' no es una imagen válida.');
      }
      $numPagina = $idx + 1;
      $extraidas = $this->llamarOpenAiPagina($apiKey, $modelo, $dataUrl, $numPagina);
      if ($suAlbaran === null || $suAlbaran === '') {
        $cand = trim((string) ($extraidas['suAlbaran'] ?? ''));
        if ($cand !== '') {
          $suAlbaran = mb_substr($cand, 0, 20);
        }
      }
      foreach ($extraidas['lineas'] as $fila) {
        if (!is_array($fila)) {
          continue;
        }
        $codigo = trim((string) ($fila['codigo'] ?? ''));
        $ean = trim((string) ($fila['ean'] ?? ''));
        $ref = $codigo !== '' ? $codigo : $ean;
        if ($ref === '') {
          continue;
        }
        $cantidad = isset($fila['cantidad']) && is_numeric($fila['cantidad']) ? (float) $fila['cantidad'] : 1.0;
        if ($cantidad <= 0) {
          $cantidad = 1.0;
        }
        $precio = isset($fila['precio']) && is_numeric($fila['precio']) ? (float) $fila['precio'] : 0.0;
        $dto = isset($fila['dto']) && is_numeric($fila['dto']) ? (float) $fila['dto'] : 0.0;
        $confianza = in_array($fila['confianza'] ?? '', ['alta', 'media', 'baja'], true)
          ? (string) $fila['confianza']
          : 'media';
        $nota = trim((string) ($fila['nota'] ?? ''));
        if ($confianza === 'baja' || $nota !== '') {
          $avisosOcr[] = 'Pág. ' . $numPagina . ' · ' . $ref . ': '
            . ($nota !== '' ? $nota : 'confianza baja');
        }
        $filas[] = [
          'codigo' => $ref,
          'cantidad' => $cantidad,
          'precio' => $precio,
          'descripcion' => trim((string) ($fila['descripcion'] ?? '')),
          'dto' => $dto,
        ];
      }
    }

    if ($filas === []) {
      throw new \InvalidArgumentException(
        'No se detectaron líneas de artículo en las páginas. Pruebe con más nitidez o use CSV / entrada manual.'
      );
    }

    $preview = $this->import->previewFilas([
      'proveedor' => $proveedor,
      'almacen' => (int) ($body['almacen'] ?? 0),
      'empresa' => (string) ($body['empresa'] ?? ''),
      'filas' => $filas,
    ]);

    $avisos = array_values(array_merge($avisosOcr, $preview['avisos'] ?? []));

    return array_merge($preview, [
      'suAlbaran' => $suAlbaran,
      'origen' => 'ocr',
      'modelo' => $modelo,
      'paginas' => count($paginas),
      'lineasDetectadas' => count($filas),
      'avisos' => $avisos,
    ]);
  }

  /**
   * @return array{suAlbaran: string, lineas: list<array<string, mixed>>}
   */
  private function llamarOpenAiPagina(string $apiKey, string $modelo, string $dataUrl, int $numPagina): array
  {
    $instrucciones = <<<'PROMPT'
Eres un asistente que digitaliza albaranes o facturas de compra de proveedores (papel o PDF escaneado).
Extrae las líneas de productos con código/referencia del proveedor, EAN si aparece, descripción, cantidad, precio unitario y descuento %.

Instrucciones:
- Ignora cabeceras, pies, totales generales, IVA, portes y direcciones; solo líneas de artículo.
- Si el precio es total de línea y no unitario, calcúlalo dividiendo entre la cantidad cuando sea claro; si no, pon precio=0 y anótalo en "nota".
- Convierte decimales con coma ("6,5") a número (6.5).
- Copia el código/referencia exactamente como aparece.
- Si un dato es dudoso, confianza "baja" y explícalo en "nota".
- Extrae también el número de albarán/documento del proveedor en "suAlbaran" si aparece (máx. 20 caracteres).
PROMPT;

    $schema = [
      'type' => 'object',
      'additionalProperties' => false,
      'properties' => [
        'suAlbaran' => ['type' => 'string'],
        'lineas' => [
          'type' => 'array',
          'items' => [
            'type' => 'object',
            'additionalProperties' => false,
            'properties' => [
              'codigo' => ['type' => 'string'],
              'ean' => ['type' => 'string'],
              'descripcion' => ['type' => 'string'],
              'cantidad' => ['type' => ['number', 'null']],
              'precio' => ['type' => ['number', 'null']],
              'dto' => ['type' => ['number', 'null']],
              'confianza' => ['type' => 'string', 'enum' => ['alta', 'media', 'baja']],
              'nota' => ['type' => 'string'],
            ],
            'required' => ['codigo', 'ean', 'descripcion', 'cantidad', 'precio', 'dto', 'confianza', 'nota'],
          ],
        ],
      ],
      'required' => ['suAlbaran', 'lineas'],
    ];

    $payload = [
      'model' => $modelo,
      'temperature' => 0,
      'messages' => [
        ['role' => 'system', 'content' => $instrucciones],
        [
          'role' => 'user',
          'content' => [
            ['type' => 'text', 'text' => "Extrae las líneas de artículos de la página {$numPagina} de este albarán de compra."],
            ['type' => 'image_url', 'image_url' => ['url' => $dataUrl, 'detail' => 'high']],
          ],
        ],
      ],
      'response_format' => [
        'type' => 'json_schema',
        'json_schema' => [
          'name' => 'albaran_compra_ocr',
          'strict' => true,
          'schema' => $schema,
        ],
      ],
    ];

    $http = HttpJsonClient::postJson(
      'https://api.openai.com/v1/chat/completions',
      $payload,
      ['Authorization' => 'Bearer ' . $apiKey],
      120
    );
    $status = $http['status'];
    $resp = $http['body'];

    $json = json_decode($resp, true);
    if ($status < 200 || $status >= 300) {
      $msg = is_array($json) ? (string) ($json['error']['message'] ?? '') : '';
      throw new \RuntimeException('OpenAI devolvió error (' . $status . ')' . ($msg !== '' ? ': ' . $msg : ''));
    }

    $content = (string) ($json['choices'][0]['message']['content'] ?? '');
    $parsed = json_decode($content, true);
    if (!is_array($parsed) || !isset($parsed['lineas']) || !is_array($parsed['lineas'])) {
      throw new \RuntimeException('La respuesta de OpenAI no contiene líneas válidas.');
    }

    return [
      'suAlbaran' => trim((string) ($parsed['suAlbaran'] ?? '')),
      'lineas' => $parsed['lineas'],
    ];
  }
}
