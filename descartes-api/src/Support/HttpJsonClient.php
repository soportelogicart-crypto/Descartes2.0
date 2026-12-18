<?php

declare(strict_types=1);

namespace Descartes\Api\Support;

/**
 * POST JSON con cURL si existe; si no, con allow_url_fopen (Apache XAMPP a veces no carga php_curl).
 */
final class HttpJsonClient
{
  /**
   * @param array<string, string> $headers
   * @return array{status: int, body: string}
   */
  public static function postJson(string $url, array $payload, array $headers = [], int $timeoutSeconds = 120): array
  {
    $body = (string) json_encode($payload, JSON_UNESCAPED_UNICODE);
    if ($body === '') {
      throw new \InvalidArgumentException('No se pudo serializar el cuerpo JSON');
    }

    $headers = array_merge([
      'Content-Type' => 'application/json',
      'Accept' => 'application/json',
    ], $headers);

    if (function_exists('curl_init')) {
      return self::postConCurl($url, $body, $headers, $timeoutSeconds);
    }

    return self::postConStream($url, $body, $headers, $timeoutSeconds);
  }

  /**
   * @param array<string, string> $headers
   * @return array{status: int, body: string}
   */
  private static function postConCurl(string $url, string $body, array $headers, int $timeoutSeconds): array
  {
    $ch = curl_init($url);
    $headerLines = [];
    foreach ($headers as $k => $v) {
      $headerLines[] = $k . ': ' . $v;
    }
    curl_setopt_array($ch, [
      CURLOPT_POST => true,
      CURLOPT_RETURNTRANSFER => true,
      CURLOPT_TIMEOUT => $timeoutSeconds,
      CURLOPT_HTTPHEADER => $headerLines,
      CURLOPT_POSTFIELDS => $body,
    ]);
    $resp = curl_exec($ch);
    $errno = curl_errno($ch);
    $err = curl_error($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($errno !== 0 || !is_string($resp)) {
      throw new \RuntimeException('No se pudo conectar con el servicio remoto (cURL): ' . $err);
    }

    return ['status' => $status, 'body' => $resp];
  }

  /**
   * @param array<string, string> $headers
   * @return array{status: int, body: string}
   */
  private static function postConStream(string $url, string $body, array $headers, int $timeoutSeconds): array
  {
    if (!ini_get('allow_url_fopen')) {
      throw new \RuntimeException(
        'Ni cURL ni allow_url_fopen están disponibles en PHP. Active extension=curl en php.ini y reinicie Apache.'
      );
    }

    $headerBlob = '';
    foreach ($headers as $k => $v) {
      $headerBlob .= $k . ': ' . $v . "\r\n";
    }

    $ctx = stream_context_create([
      'http' => [
        'method' => 'POST',
        'header' => $headerBlob,
        'content' => $body,
        'timeout' => $timeoutSeconds,
        'ignore_errors' => true,
      ],
      'ssl' => [
        'verify_peer' => true,
        'verify_peer_name' => true,
      ],
    ]);

    $resp = @file_get_contents($url, false, $ctx);
    if ($resp === false) {
      $err = error_get_last();
      throw new \RuntimeException(
        'No se pudo conectar con el servicio remoto: ' . (string) ($err['message'] ?? 'error de red')
      );
    }

    $status = 0;
    if (isset($http_response_header) && is_array($http_response_header)) {
      foreach ($http_response_header as $line) {
        if (preg_match('#^HTTP/\S+\s+(\d{3})#', (string) $line, $m)) {
          $status = (int) $m[1];
          break;
        }
      }
    }

    return ['status' => $status > 0 ? $status : 200, 'body' => $resp];
  }
}
