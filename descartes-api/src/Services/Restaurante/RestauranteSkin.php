<?php

declare(strict_types=1);

namespace Descartes\Api\Services\Restaurante;

use PDO;

/**
 * Aspecto (skin) del TPV y de las salas de una tienda. Se guarda en Empresas_Ges.RestSkin.
 * Los skins se definen en el cliente (descartes-gestion/src/config/restaurante-skins.ts); aquí solo
 * se valida el identificador.
 */
final class RestauranteSkin
{
  public const POR_DEFECTO = 'clasico';
  public const VALIDOS = ['clasico', 'loxarel'];

  /** Skin de la tienda. Sin columna (esquema sin migrar), vacío o desconocido: el clásico. */
  public static function de(PDO $pdo, string $empresa): string
  {
    try {
      $st = $pdo->prepare('SELECT RestSkin FROM Empresas_Ges WHERE Codigo = :empresa');
      $st->execute(['empresa' => $empresa]);
      $valor = strtolower(trim((string) $st->fetchColumn()));
    } catch (\Throwable) {
      return self::POR_DEFECTO;
    }
    return in_array($valor, self::VALIDOS, true) ? $valor : self::POR_DEFECTO;
  }
}
