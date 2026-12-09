<?php

declare(strict_types=1);

namespace Descartes\Api\Services\Inventario;

use Descartes\Api\Repositories\ArtBarrasRepository;
use Descartes\Api\Services\TiendaAlmacenService;
use PDO;

/**
 * Interpreta fotos o páginas escaneadas de la hoja de recuento de inventario usando OpenAI Vision
 * (GPT-4o) y cruza las cantidades detectadas con el catálogo y el recuento actual del almacén.
 */
final class InventarioOcrService
{
  private PDO $pdo;
  private ArtBarrasRepository $barras;
  private TiendaAlmacenService $tiendas;

  public function __construct(PDO $pdo, ArtBarrasRepository $barras, TiendaAlmacenService $tiendas)
  {
    $this->pdo = $pdo;
    $this->barras = $barras;
    $this->tiendas = $tiendas;
  }

  /**
   * @param array<string, mixed> $body
   * @return array<string, mixed>
   */
  public function interpretarHoja(array $body): array
  {
    $apiKey = trim((string) ($_ENV['OPENAI_API_KEY'] ?? getenv('OPENAI_API_KEY') ?: ''));
    if ($apiKey === '') {
      throw new \InvalidArgumentException(
        'Falta configurar OPENAI_API_KEY en descartes-api/.env para interpretar hojas de inventario.'
      );
    }

    $modelo = trim((string) ($_ENV['OPENAI_VISION_MODEL'] ?? getenv('OPENAI_VISION_MODEL') ?: 'gpt-4o'));
    $empresa = trim((string) ($body['empresa'] ?? ''));
    $almacen = (int) ($body['almacen'] ?? 0);
    if ($almacen <= 0 && $empresa !== '') {
      $almacen = (int) ($this->tiendas->getAlmacenPrincipal($empresa) ?? 0);
    }
    if ($almacen <= 0) {
      throw new \InvalidArgumentException('Indique el almacén');
    }
    $this->tiendas->assertAlmacenActivo($almacen);

    $paginas = $body['paginas'] ?? null;
    if (!is_array($paginas) || $paginas === []) {
      throw new \InvalidArgumentException('Adjunte al menos una foto o página de PDF.');
    }
    if (count($paginas) > 20) {
      throw new \InvalidArgumentException('Se admiten como máximo 20 páginas por interpretación.');
    }

    $contadoActual = $this->contadoActualPorAlmacen($almacen);
    $lineas = [];

    foreach (array_values($paginas) as $idx => $dataUrl) {
      if (!is_string($dataUrl) || !preg_match('#^data:image/(jpeg|jpg|png|webp);base64,[A-Za-z0-9+/=\s]+$#i', $dataUrl)) {
        throw new \InvalidArgumentException('La página ' . ($idx + 1) . ' no es una imagen válida.');
      }
      $numPagina = $idx + 1;
      $extraidas = $this->llamarOpenAiPagina($apiKey, $modelo, $dataUrl, $numPagina);

      foreach ($extraidas as $fila) {
        $codigoLeido = trim((string) ($fila['codigo'] ?? ''));
        $eanLeido = trim((string) ($fila['ean'] ?? ''));
        $descLeida = trim((string) ($fila['descripcion'] ?? ''));
        $cantidad = isset($fila['cantidad']) && $fila['cantidad'] !== null && is_numeric($fila['cantidad'])
          ? round((float) $fila['cantidad'], 4)
          : null;
        $confianza = in_array($fila['confianza'] ?? '', ['alta', 'media', 'baja'], true)
          ? (string) $fila['confianza']
          : 'media';
        $nota = trim((string) ($fila['nota'] ?? ''));

        // Saltar filas completamente vacías (ni código ni cantidad).
        if ($codigoLeido === '' && $eanLeido === '' && $cantidad === null) {
          continue;
        }

        // Cruce con catálogo (primero por código, si no por EAN).
        $resuelto = null;
        if ($codigoLeido !== '') {
          $resuelto = $this->barras->resolverReferencia($codigoLeido);
        }
        if ($resuelto === null && $eanLeido !== '') {
          $resuelto = $this->barras->resolverReferencia($eanLeido);
        }

        $codigoFinal = $resuelto !== null ? (string) $resuelto['codigo'] : $codigoLeido;
        $existe = $resuelto !== null;
        $descCatalogo = $existe ? $this->descripcionArticulo($codigoFinal) : '';

        $lineas[] = [
          'pagina' => $numPagina,
          'articulo' => $codigoFinal,
          'codigoLeido' => $codigoLeido,
          'eanLeido' => $eanLeido,
          'descripcionLeida' => $descLeida,
          'descripcionCatalogo' => $descCatalogo,
          'existe' => $existe,
          'contadoActual' => $existe && array_key_exists($codigoFinal, $contadoActual) ? $contadoActual[$codigoFinal] : null,
          'cantidad' => $cantidad,
          'confianza' => $confianza,
          'nota' => $nota,
        ];
      }
    }

    return [
      'empresa' => $empresa,
      'almacen' => $almacen,
      'modelo' => $modelo,
      'paginas' => count($paginas),
      'lineas' => $lineas,
    ];
  }

  /**
   * @return list<array<string, mixed>>
   */
  private function llamarOpenAiPagina(string $apiKey, string $modelo, string $dataUrl, int $numPagina): array
  {
    if (!function_exists('curl_init')) {
      throw new \RuntimeException('La extensión PHP cURL no está disponible en el servidor.');
    }

    $instrucciones = <<<'PROMPT'
Eres un asistente que digitaliza hojas impresas de recuento de inventario rellenadas a mano.
La hoja tiene una tabla agrupada por familias (ignora las filas de cabecera de familia como "FAMILIA 10 VINS" o "SIN FAMILIA") y columnas:
Código, Código de barras (puede estar vacío), Descripción, Unidad, opcionalmente Stock teórico (ignóralo, NO lo devuelvas como cantidad), Contado (escrito a mano) y Notas.

Instrucciones:
- Extrae cada fila de artículo que tenga una cantidad escrita a mano en la columna "Contado" (o una marca/tachadura relevante).
- Si la columna "Contado" está en blanco para un artículo, omite la fila o pon cantidad=null solo si hay una nota escrita a mano.
- Convierte decimales escritos con coma (ej. "6,5") a número decimal (6.5).
- Si hay un número tachado y otro escrito al lado o encima, toma el número final corregido e indícalo en "nota" con confianza "media".
- Si un número es difícil de leer o ambiguo, pon confianza "baja" y explícalo brevemente en "nota".
- Copia el código de artículo exactamente como aparece impreso.
PROMPT;

    $schema = [
      'type' => 'object',
      'additionalProperties' => false,
      'properties' => [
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
              'confianza' => ['type' => 'string', 'enum' => ['alta', 'media', 'baja']],
              'nota' => ['type' => 'string'],
            ],
            'required' => ['codigo', 'ean', 'descripcion', 'cantidad', 'confianza', 'nota'],
          ],
        ],
      ],
      'required' => ['lineas'],
    ];

    $payload = [
      'model' => $modelo,
      'temperature' => 0,
      'messages' => [
        ['role' => 'system', 'content' => $instrucciones],
        [
          'role' => 'user',
          'content' => [
            ['type' => 'text', 'text' => "Extrae las cantidades contadas a mano de la página {$numPagina} de esta hoja de recuento."],
            ['type' => 'image_url', 'image_url' => ['url' => $dataUrl, 'detail' => 'high']],
          ],
        ],
      ],
      'response_format' => [
        'type' => 'json_schema',
        'json_schema' => [
          'name' => 'hoja_recuento_inventario',
          'strict' => true,
          'schema' => $schema,
        ],
      ],
    ];

    $ch = curl_init('https://api.openai.com/v1/chat/completions');
    curl_setopt_array($ch, [
      CURLOPT_POST => true,
      CURLOPT_RETURNTRANSFER => true,
      CURLOPT_TIMEOUT => 90,
      CURLOPT_HTTPHEADER => [
        'Content-Type: application/json',
        'Authorization: Bearer ' . $apiKey,
      ],
      CURLOPT_POSTFIELDS => (string) json_encode($payload, JSON_UNESCAPED_UNICODE),
    ]);

    $resp = curl_exec($ch);
    $errno = curl_errno($ch);
    $err = curl_error($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($errno !== 0 || !is_string($resp)) {
      throw new \RuntimeException('No se pudo conectar con OpenAI: ' . $err);
    }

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

    return $parsed['lineas'];
  }

  /** @return array<string, float> */
  private function contadoActualPorAlmacen(int $almacen): array
  {
    $st = $this->pdo->prepare('SELECT RTRIM(Articulo) AS articulo, ISNULL(Inventario, 0) AS contado FROM Inventario WHERE Almacen = :a');
    $st->execute(['a' => $almacen]);
    $out = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
      $art = trim((string) ($row['articulo'] ?? ''));
      if ($art !== '') {
        $out[$art] = round((float) $row['contado'], 4);
      }
    }

    return $out;
  }

  private function descripcionArticulo(string $codigo): string
  {
    $st = $this->pdo->prepare('SELECT TOP 1 RTRIM(ISNULL(Descripcion, \'\')) FROM Articulos WHERE RTRIM(Codigo) = :c');
    $st->execute(['c' => $codigo]);
    $val = $st->fetchColumn();

    return is_string($val) ? $val : '';
  }
}
