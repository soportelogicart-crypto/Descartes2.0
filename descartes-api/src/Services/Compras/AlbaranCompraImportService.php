<?php

declare(strict_types=1);

namespace Descartes\Api\Services\Compras;

use Descartes\Api\Repositories\ArtBarrasRepository;
use PDO;

/**
 * Vista previa de líneas importadas (CSV / PDF) sin persistir albarán.
 */
final class AlbaranCompraImportService
{
  private PDO $pdo;
  private ArtBarrasRepository $barras;

  public function __construct(PDO $pdo, ArtBarrasRepository $barras)
  {
    $this->pdo = $pdo;
    $this->barras = $barras;
  }

  /**
   * @param array<string, mixed> $body
   * @return array{lineas: list<array<string, mixed>>, avisos: list<string>}
   */
  public function previewFilas(array $body): array
  {
    $proveedor = trim((string) ($body['proveedor'] ?? ''));
    if ($proveedor === '') {
      throw new \InvalidArgumentException('Indique el proveedor');
    }
    $this->assertProveedorActivo($proveedor);

    $filas = $body['filas'] ?? [];
    if (!is_array($filas) || $filas === []) {
      throw new \InvalidArgumentException('No hay filas para importar');
    }

    $almacen = (int) ($body['almacen'] ?? 0);
    $lineas = [];
    $avisos = [];

    foreach ($filas as $i => $fila) {
      if (!is_array($fila)) {
        continue;
      }
      $codigoLeido = trim((string) ($fila['codigo'] ?? ''));
      if ($codigoLeido === '') {
        continue;
      }
      $cantidad = (float) ($fila['cantidad'] ?? 1);
      if ($cantidad <= 0) {
        $cantidad = 1;
      }
      $precio = (float) ($fila['precio'] ?? 0);
      $descripcionLeida = trim((string) ($fila['descripcion'] ?? ''));
      $dto = (float) ($fila['dto'] ?? 0);

      $hit = $this->barras->resolverReferencia($codigoLeido);
      $sugerencias = [];
      if ($hit === null) {
        $sugerencias = $this->sugerirArticulos($proveedor, $codigoLeido, $descripcionLeida);
        if (count($sugerencias) === 1 && ($sugerencias[0]['score'] ?? 0) >= 0.85) {
          $hit = [
            'codigo' => (string) $sugerencias[0]['codigo'],
            'matchPor' => 'sugerencia',
            'unidadesPaquete' => 1.0,
          ];
          $avisos[] = 'Fila ' . ($i + 1) . ': «' . $codigoLeido . '» resuelto por sugerencia → '
            . $hit['codigo'];
        }
      }
      if ($hit === null) {
        $lineas[] = array_merge(
          $this->filaPreview(
            $codigoLeido,
            '',
            $descripcionLeida,
            $cantidad,
            $precio,
            $dto,
            'no_encontrado',
            'Artículo no encontrado',
            $almacen
          ),
          ['sugerencias' => $sugerencias]
        );
        $avisos[] = 'Fila ' . ($i + 1) . ': no se encontró «' . $codigoLeido . '»'
          . ($sugerencias !== [] ? ' (hay sugerencias)' : '');
        continue;
      }

      $codigo = $hit['codigo'];
      $estadoArticulo = $this->estadoArticuloCompra($codigo);
      if ($estadoArticulo !== null) {
        $lineas[] = $this->filaPreview(
          $codigoLeido,
          $codigo,
          $descripcionLeida,
          $cantidad,
          $precio,
          $dto,
          'bloqueado',
          $estadoArticulo,
          $almacen
        );
        $avisos[] = 'Fila ' . ($i + 1) . ': ' . $estadoArticulo;
        continue;
      }

      $descMaestro = $this->descripcionArticulo($codigo);
      $lineas[] = $this->filaPreview(
        $codigoLeido,
        $codigo,
        $descripcionLeida !== '' ? $descripcionLeida : $descMaestro,
        $cantidad,
        $precio,
        $dto,
        'ok',
        'OK',
        $almacen
      );
    }

    if ($lineas === []) {
      throw new \InvalidArgumentException('Ninguna fila válida tras el análisis');
    }

    return ['lineas' => $lineas, 'avisos' => $avisos];
  }

  private function assertProveedorActivo(string $codigo): void
  {
    $stmt = $this->pdo->prepare(
      'SELECT ISNULL(Baja, 0) AS Baja FROM Proveedores WHERE RTRIM(Codigo) = :c'
    );
    $stmt->execute(['c' => $codigo]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($row === false) {
      throw new \InvalidArgumentException('Proveedor no encontrado: ' . $codigo);
    }
    if ((int) ($row['Baja'] ?? 0) === 1) {
      throw new \InvalidArgumentException('Proveedor dado de baja: ' . $codigo);
    }
  }

  private function estadoArticuloCompra(string $codigo): ?string
  {
    $stmt = $this->pdo->prepare(
      'SELECT ISNULL(a.BloqueoCompra, 0) AS BloqueoCompra,
              ISNULL(a2.BloqueadoCompra, 0) AS BloqueadoCompra
       FROM Articulos a
       LEFT JOIN Articulos2 a2 ON RTRIM(a2.Codigo) = RTRIM(a.Codigo)
       WHERE RTRIM(a.Codigo) = :c'
    );
    $stmt->execute(['c' => $codigo]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($row === false) {
      return 'Artículo no encontrado';
    }
    if ((int) ($row['BloqueoCompra'] ?? 0) === 1 || (int) ($row['BloqueadoCompra'] ?? 0) === 1) {
      return 'Bloqueado para compra';
    }
    return null;
  }

  private function descripcionArticulo(string $codigo): string
  {
    $stmt = $this->pdo->prepare(
      'SELECT TOP 1 RTRIM(ISNULL(Descripcion, \'\')) FROM Articulos WHERE RTRIM(Codigo) = :c'
    );
    $stmt->execute(['c' => $codigo]);
    $d = $stmt->fetchColumn();
    return $d !== false ? trim((string) $d) : '';
  }

  /**
   * Sugerencias cuando no hay match exacto: mismo proveedor habitual o descripción parecida.
   *
   * @return list<array{codigo: string, descripcion: string, score: float, motivo: string}>
   */
  private function sugerirArticulos(string $proveedor, string $codigoLeido, string $descripcionLeida): array
  {
    $candidatos = [];
    $codigoNorm = $this->normalizarBusqueda($codigoLeido);
    $descNorm = $this->normalizarBusqueda($descripcionLeida);

    if ($proveedor !== '') {
      $st = $this->pdo->prepare(
        'SELECT TOP 30 RTRIM(a.Codigo) AS Codigo, RTRIM(ISNULL(a.Descripcion, \'\')) AS Descripcion
         FROM Articulos a
         WHERE RTRIM(ISNULL(a.UltProveedor, \'\')) = :p
           AND a.FechaBaja IS NULL'
      );
      $st->execute(['p' => $proveedor]);
      foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
        $candidatos[] = [
          'codigo' => trim((string) ($row['Codigo'] ?? '')),
          'descripcion' => trim((string) ($row['Descripcion'] ?? '')),
          'motivo' => 'mismo proveedor',
        ];
      }
    }

    if ($descripcionLeida !== '' && mb_strlen($descripcionLeida) >= 4) {
      $like = '%' . str_replace(['%', '_'], '', mb_substr($descripcionLeida, 0, 40)) . '%';
      $st = $this->pdo->prepare(
        'SELECT TOP 20 RTRIM(Codigo) AS Codigo, RTRIM(ISNULL(Descripcion, \'\')) AS Descripcion
         FROM Articulos
         WHERE Descripcion LIKE :d AND FechaBaja IS NULL'
      );
      $st->execute(['d' => $like]);
      foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
        $candidatos[] = [
          'codigo' => trim((string) ($row['Codigo'] ?? '')),
          'descripcion' => trim((string) ($row['Descripcion'] ?? '')),
          'motivo' => 'descripción similar',
        ];
      }
    }

    if ($codigoNorm !== '' && mb_strlen($codigoNorm) >= 3) {
      $likeCod = '%' . str_replace(['%', '_'], '', mb_substr($codigoLeido, 0, 18)) . '%';
      $st = $this->pdo->prepare(
        'SELECT TOP 15 RTRIM(Codigo) AS Codigo, RTRIM(ISNULL(Descripcion, \'\')) AS Descripcion
         FROM Articulos
         WHERE (Codigo LIKE :c OR Alternativo LIKE :c2) AND FechaBaja IS NULL'
      );
      $st->execute(['c' => $likeCod, 'c2' => $likeCod]);
      foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
        $candidatos[] = [
          'codigo' => trim((string) ($row['Codigo'] ?? '')),
          'descripcion' => trim((string) ($row['Descripcion'] ?? '')),
          'motivo' => 'código parcial',
        ];
      }
    }

    $porCodigo = [];
    foreach ($candidatos as $c) {
      if ($c['codigo'] === '') {
        continue;
      }
      $score = $this->puntuarSugerencia($codigoNorm, $descNorm, $c['codigo'], $c['descripcion']);
      if ($score < 0.35) {
        continue;
      }
      $prev = $porCodigo[$c['codigo']] ?? null;
      if ($prev === null || $score > $prev['score']) {
        $porCodigo[$c['codigo']] = [
          'codigo' => $c['codigo'],
          'descripcion' => $c['descripcion'],
          'score' => round($score, 3),
          'motivo' => $c['motivo'],
        ];
      }
    }

    $lista = array_values($porCodigo);
    usort($lista, static fn (array $a, array $b): int => $b['score'] <=> $a['score']);
    return array_slice($lista, 0, 5);
  }

  private function puntuarSugerencia(
    string $codigoNorm,
    string $descNorm,
    string $codigoCand,
    string $descCand
  ): float {
    $score = 0.0;
    $codCand = $this->normalizarBusqueda($codigoCand);
    $descCandN = $this->normalizarBusqueda($descCand);

    if ($codigoNorm !== '' && $codCand !== '') {
      if ($codigoNorm === $codCand) {
        $score += 1.0;
      } elseif (str_contains($codCand, $codigoNorm) || str_contains($codigoNorm, $codCand)) {
        $score += 0.7;
      } elseif (levenshtein(mb_substr($codigoNorm, 0, 18), mb_substr($codCand, 0, 18)) <= 2) {
        $score += 0.55;
      }
    }

    if ($descNorm !== '' && $descCandN !== '') {
      similar_text($descNorm, $descCandN, $pct);
      $score += max(0.0, ((float) $pct) / 100.0) * 0.9;
      if (str_contains($descCandN, $descNorm) || str_contains($descNorm, $descCandN)) {
        $score += 0.25;
      }
    }

    return min(1.0, $score);
  }

  private function normalizarBusqueda(string $texto): string
  {
    $t = mb_strtolower(trim($texto));
    if (class_exists(\Normalizer::class) && function_exists('normalizer_normalize')) {
      $n = normalizer_normalize($t, \Normalizer::FORM_D);
      if (is_string($n) && $n !== '') {
        $t = $n;
      }
    }
    $t = preg_replace('/\p{M}/u', '', $t) ?? $t;
    $t = preg_replace('/[^a-z0-9]+/u', ' ', $t) ?? $t;
    return trim(preg_replace('/\s+/', ' ', $t) ?? $t);
  }

  /**
   * @return array<string, mixed>
   */
  private function filaPreview(
    string $codigoLeido,
    string $articulo,
    string $descripcion,
    float $cantidad,
    float $precio,
    float $dto,
    string $estado,
    string $estadoLabel,
    int $almacen
  ): array {
    return [
      'codigoLeido' => $codigoLeido,
      'articulo' => $articulo,
      'descripcion' => $descripcion,
      'cantidad' => $cantidad,
      'precio' => $precio,
      'pjeDto' => 0,
      'dto1' => $dto,
      'dto2' => 0,
      'dto3' => 0,
      'almacen' => $almacen > 0 ? $almacen : null,
      'estado' => $estado,
      'estadoLabel' => $estadoLabel,
      'sugerencias' => [],
    ];
  }
}
