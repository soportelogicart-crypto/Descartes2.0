<?php

declare(strict_types=1);

namespace Descartes\Api\Services;

use InvalidArgumentException;
use PDO;

/**
 * Sincronización de la cuenta contable (400/410…) de un proveedor en [Cuentas]
 * con los datos actuales de su ficha en [Proveedores].
 */
final class ProveedorCuentaContableService
{
  private PDO $pdo;

  public function __construct(PDO $pdo)
  {
    $this->pdo = $pdo;
  }

  /** @return array<string, mixed> */
  public function sincronizar(string $codigoProveedor): array
  {
    $proveedor = $this->proveedor($codigoProveedor);
    $cuenta = $this->cuentaDeProveedor($proveedor);
    if ($cuenta === null) {
      return [
        'sincronizado' => false,
        'motivo' => 'El proveedor no tiene cuenta contable asignada',
        'cuenta' => null,
      ];
    }

    if (!$this->existeCuenta($cuenta)) {
      return [
        'sincronizado' => false,
        'motivo' => "La cuenta {$cuenta} no existe en el plan contable",
        'cuenta' => $cuenta,
      ];
    }

    $formaPago = $this->textoCorto($proveedor['FormaPago'] ?? null, 3);
    $stmt = $this->pdo->prepare(
      'UPDATE [Cuentas]
       SET [Descripcion] = :descripcion,
           [Nif] = :nif,
           [Direccion] = :direccion,
           [Poblacion] = :poblacion,
           [CodPostal] = :codPostal,
           [Provincia] = :provincia,
           [Pais] = :pais,
           [Telefono] = :telefono,
           [Fax] = :fax,
           [FormaPago] = :formaPago,
           [Tipo] = :tipo
       WHERE [Codigo] = :cuenta'
    );
    $stmt->execute([
      'descripcion' => $this->textoCorto($proveedor['RazonSocial'] ?? null, 40) ?? '',
      'nif' => $this->textoCorto($proveedor['NIF'] ?? null, 16),
      'direccion' => $this->textoCorto($proveedor['Direccion'] ?? null, 40),
      'poblacion' => $this->textoCorto($proveedor['Poblacion'] ?? null, 40),
      'codPostal' => $this->textoCorto($proveedor['CodigoPostal'] ?? null, 6),
      'provincia' => $this->textoCorto($proveedor['Provincia'] ?? null, 20),
      'pais' => $this->textoCorto($proveedor['Pais'] ?? null, 40),
      'telefono' => $this->textoCorto($proveedor['Telefono1'] ?? null, 12),
      'fax' => $this->textoCorto($proveedor['Fax'] ?? null, 12),
      'formaPago' => $formaPago,
      'tipo' => $this->tipoDeFormaPago($formaPago),
      'cuenta' => $cuenta,
    ]);

    return [
      'sincronizado' => true,
      'cuenta' => $cuenta,
      'codigo' => rtrim((string) $proveedor['Codigo']),
    ];
  }

  /** @return array<string, mixed> */
  private function proveedor(string $codigoProveedor): array
  {
    $codigo = trim($codigoProveedor);
    if ($codigo === '') {
      throw new InvalidArgumentException('Codigo de proveedor obligatorio');
    }

    $stmt = $this->pdo->prepare(
      'SELECT TOP 1 [Codigo], [RazonSocial], [NIF], [Direccion], [Poblacion], [CodigoPostal],
              [Provincia], [Pais], [Telefono1], [Fax], [FormaPago], [CuentaCtb]
       FROM [Proveedores]
       WHERE RTRIM([Codigo]) = :codigo'
    );
    $stmt->execute(['codigo' => $codigo]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($row === false) {
      throw new InvalidArgumentException('Proveedor no encontrado');
    }

    return $row;
  }

  /** @param array<string, mixed> $proveedor */
  private function cuentaDeProveedor(array $proveedor): ?string
  {
    $valor = (float) ($proveedor['CuentaCtb'] ?? 0);
    if ($valor <= 0) {
      return null;
    }

    return number_format($valor, 0, '', '');
  }

  private function existeCuenta(string $cuenta): bool
  {
    $stmt = $this->pdo->prepare('SELECT TOP 1 1 FROM [Cuentas] WHERE RTRIM([Codigo]) = :cuenta');
    $stmt->execute(['cuenta' => $cuenta]);

    return (bool) $stmt->fetchColumn();
  }

  private function tipoDeFormaPago(?string $formaPago): ?string
  {
    if ($formaPago === null || $formaPago === '') {
      return null;
    }
    $stmt = $this->pdo->prepare(
      'SELECT TOP 1 [Tipo] FROM [FormasPago] WHERE RTRIM([Codigo]) = :codigo'
    );
    $stmt->execute(['codigo' => $formaPago]);
    $tipo = $stmt->fetchColumn();
    if ($tipo === false || $tipo === null) {
      return null;
    }
    $limpio = trim((string) $tipo);

    return $limpio === '' ? null : substr($limpio, 0, 1);
  }

  private function textoCorto(mixed $valor, int $max): ?string
  {
    $texto = trim((string) ($valor ?? ''));
    if ($texto === '') {
      return null;
    }

    return function_exists('mb_substr') ? mb_substr($texto, 0, $max) : substr($texto, 0, $max);
  }
}
