<?php

declare(strict_types=1);

namespace Descartes\Api\Support;

use PHPMailer\PHPMailer\PHPMailer;

/** Varias direcciones en un envío. El límite es el del servidor de correo. */
final class DestinatariosCorreo
{
  /** @return list<string> */
  public static function lista(string $texto): array
  {
    $partes = preg_split('/[;,]+/', $texto) ?: [];
    $out = [];
    foreach ($partes as $parte) {
      $email = trim((string) $parte);
      if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $out[$email] = $email;
      }
    }

    return array_values($out);
  }

  /**
   * Recorta una lista de direcciones a $max caracteres sin cortar ninguna a la mitad.
   * Si cabe entera se devuelve tal cual; si no, se conservan las primeras direcciones completas.
   * Solo para copias en columnas mas cortas (p. ej. la contabilidad); no afecta al envio.
   */
  public static function recortar(string $texto, int $max): string
  {
    $texto = trim($texto);
    if (mb_strlen($texto) <= $max) {
      return $texto;
    }
    $partes = preg_split('/[;,]+/', $texto) ?: [];
    $out = '';
    foreach ($partes as $parte) {
      $email = trim((string) $parte);
      if ($email === '') {
        continue;
      }
      $candidato = $out === '' ? $email : $out . ', ' . $email;
      if (mb_strlen($candidato) > $max) {
        break;
      }
      $out = $candidato;
    }

    return $out !== '' ? $out : mb_substr($texto, 0, $max);
  }

  public static function anadir(PHPMailer $mail, string $texto, string $nombre = ''): string
  {
    $lista = self::lista($texto);
    if ($lista === []) {
      throw new \InvalidArgumentException('Indique una dirección de email válida');
    }
    foreach ($lista as $i => $email) {
      $mail->addAddress($email, $i === 0 ? $nombre : '');
    }

    return implode(', ', $lista);
  }
}
