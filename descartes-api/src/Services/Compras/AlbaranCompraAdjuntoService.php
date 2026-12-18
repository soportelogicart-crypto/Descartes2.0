<?php

declare(strict_types=1);

namespace Descartes\Api\Services\Compras;

/**
 * Guarda y consulta PDF/imágenes asociados a un albarán de compra en disco
 * (storage/compras-adjuntos/{empresa}/{albaran}/).
 */
final class AlbaranCompraAdjuntoService
{
  private string $raiz;

  public function __construct(?string $raiz = null)
  {
    $this->raiz = $raiz
      ?? (dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'compras-adjuntos');
  }

  /**
   * @return list<array<string, mixed>>
   */
  public function listar(string $empresa, int $albaran): array
  {
    $dir = $this->dirAlbaran($empresa, $albaran);
    $meta = $this->leerMeta($dir);
    return $meta['items'] ?? [];
  }

  /**
   * @param array<string, mixed> $body nombre, mimeType?, contenidoBase64
   * @return array<string, mixed>
   */
  public function guardar(string $empresa, int $albaran, array $body): array
  {
    $empresa = $this->normalizarEmpresa($empresa);
    if ($albaran <= 0) {
      throw new \InvalidArgumentException('Albarán no válido');
    }
    $nombre = $this->sanearNombre((string) ($body['nombre'] ?? 'documento.pdf'));
    $mime = trim((string) ($body['mimeType'] ?? '')) ?: $this->mimeDesdeNombre($nombre);
    $b64 = preg_replace('/\s+/', '', (string) ($body['contenidoBase64'] ?? '')) ?? '';
    if ($b64 === '') {
      throw new \InvalidArgumentException('Falta el contenido del fichero');
    }
    $raw = base64_decode($b64, true);
    if ($raw === false || $raw === '') {
      throw new \InvalidArgumentException('Contenido base64 no válido');
    }
    if (strlen($raw) > 25 * 1024 * 1024) {
      throw new \InvalidArgumentException('El fichero supera 25 MB');
    }

    $dir = $this->dirAlbaran($empresa, $albaran);
    if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
      throw new \RuntimeException('No se pudo crear la carpeta de adjuntos');
    }

    $id = date('YmdHis') . '_' . bin2hex(random_bytes(3));
    $ext = pathinfo($nombre, PATHINFO_EXTENSION);
    $archivo = $id . ($ext !== '' ? '.' . strtolower($ext) : '');
    $ruta = $dir . DIRECTORY_SEPARATOR . $archivo;
    if (@file_put_contents($ruta, $raw) === false) {
      throw new \RuntimeException('No se pudo guardar el adjunto');
    }

    $item = [
      'id' => $id,
      'nombre' => $nombre,
      'archivo' => $archivo,
      'mimeType' => $mime,
      'tamano' => strlen($raw),
      'creadoEn' => date('c'),
    ];
    $meta = $this->leerMeta($dir);
    $meta['items'][] = $item;
    $this->escribirMeta($dir, $meta);

    return $item;
  }

  /**
   * @return array{id: string, nombre: string, mimeType: string, contenidoBase64: string, tamano: int}
   */
  public function obtener(string $empresa, int $albaran, string $id): array
  {
    $dir = $this->dirAlbaran($empresa, $albaran);
    $item = $this->buscarItem($dir, $id);
    if ($item === null) {
      throw new \InvalidArgumentException('Adjunto no encontrado');
    }
    $ruta = $dir . DIRECTORY_SEPARATOR . $item['archivo'];
    if (!is_file($ruta)) {
      throw new \InvalidArgumentException('Fichero de adjunto no encontrado en disco');
    }
    $raw = file_get_contents($ruta);
    if ($raw === false) {
      throw new \RuntimeException('No se pudo leer el adjunto');
    }

    return [
      'id' => $item['id'],
      'nombre' => $item['nombre'],
      'mimeType' => $item['mimeType'],
      'tamano' => strlen($raw),
      'contenidoBase64' => base64_encode($raw),
    ];
  }

  public function eliminar(string $empresa, int $albaran, string $id): void
  {
    $dir = $this->dirAlbaran($empresa, $albaran);
    $meta = $this->leerMeta($dir);
    $restantes = [];
    $borrado = null;
    foreach ($meta['items'] as $item) {
      if (($item['id'] ?? '') === $id) {
        $borrado = $item;
        continue;
      }
      $restantes[] = $item;
    }
    if ($borrado === null) {
      throw new \InvalidArgumentException('Adjunto no encontrado');
    }
    $ruta = $dir . DIRECTORY_SEPARATOR . ($borrado['archivo'] ?? '');
    if (is_file($ruta)) {
      @unlink($ruta);
    }
    $meta['items'] = $restantes;
    $this->escribirMeta($dir, $meta);
  }

  private function dirAlbaran(string $empresa, int $albaran): string
  {
    $empresa = $this->normalizarEmpresa($empresa);
    return $this->raiz
      . DIRECTORY_SEPARATOR . $empresa
      . DIRECTORY_SEPARATOR . (string) $albaran;
  }

  private function normalizarEmpresa(string $empresa): string
  {
    $e = preg_replace('/[^a-zA-Z0-9_-]/', '', trim($empresa)) ?? '';
    if ($e === '') {
      throw new \InvalidArgumentException('Empresa no válida');
    }
    return $e;
  }

  private function sanearNombre(string $nombre): string
  {
    $n = trim(str_replace(["\0", '/', '\\'], '', $nombre));
    if ($n === '') {
      return 'documento.bin';
    }
    return mb_substr($n, 0, 180);
  }

  private function mimeDesdeNombre(string $nombre): string
  {
    $ext = strtolower(pathinfo($nombre, PATHINFO_EXTENSION));
    return match ($ext) {
      'pdf' => 'application/pdf',
      'png' => 'image/png',
      'jpg', 'jpeg' => 'image/jpeg',
      'gif' => 'image/gif',
      'webp' => 'image/webp',
      'csv' => 'text/csv',
      default => 'application/octet-stream',
    };
  }

  /**
   * @return array{items: list<array<string, mixed>>}
   */
  private function leerMeta(string $dir): array
  {
    $path = $dir . DIRECTORY_SEPARATOR . 'meta.json';
    if (!is_file($path)) {
      return ['items' => []];
    }
    $json = file_get_contents($path);
    $data = is_string($json) ? json_decode($json, true) : null;
    if (!is_array($data) || !isset($data['items']) || !is_array($data['items'])) {
      return ['items' => []];
    }
    return ['items' => array_values($data['items'])];
  }

  /**
   * @param array{items: list<array<string, mixed>>} $meta
   */
  private function escribirMeta(string $dir, array $meta): void
  {
    $path = $dir . DIRECTORY_SEPARATOR . 'meta.json';
    $json = json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    if ($json === false || @file_put_contents($path, $json) === false) {
      throw new \RuntimeException('No se pudo actualizar el índice de adjuntos');
    }
  }

  /**
   * @return array<string, mixed>|null
   */
  private function buscarItem(string $dir, string $id): ?array
  {
    $id = trim($id);
    foreach ($this->leerMeta($dir)['items'] as $item) {
      if (($item['id'] ?? '') === $id) {
        return $item;
      }
    }
    return null;
  }
}
