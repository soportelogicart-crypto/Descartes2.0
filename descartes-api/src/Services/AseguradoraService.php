<?php

declare(strict_types=1);

namespace Descartes\Api\Services;

use Descartes\Api\Repositories\ClientesRiesgoRepository;
use Descartes\Api\Services\Instalacion\MejorasGestionSchema;
use PDO;

/**
 * Aseguradora de crédito de pedidos y albaranes.
 *
 * Al crear un documento sin indicar aseguradora se propone la del cliente y, si no tiene, la de la
 * tienda (empresa). Después queda grabada en el propio documento: cambiar luego el cliente o la
 * tienda no la recalcula. Solo se pueden asignar aseguradoras activas; un documento histórico
 * conserva la suya aunque se haya desactivado.
 */
final class AseguradoraService
{
  private PDO $pdo;

  public function __construct(PDO $pdo)
  {
    $this->pdo = $pdo;
    try {
      MejorasGestionSchema::asegurar($pdo);
    } catch (\Throwable $e) {
      // Sin esquema ampliado el resto del programa sigue funcionando sin aseguradoras.
    }
  }

  /** @return array{codigo: string, nombre: string, activo: bool}|null */
  public function obtener(?string $codigo): ?array
  {
    $codigo = trim((string) $codigo);
    if ($codigo === '') {
      return null;
    }
    $stmt = $this->pdo->prepare(
      'SELECT [Codigo], [Nombre], [Baja] FROM [Aseguradoras] WHERE RTRIM([Codigo]) = :c'
    );
    $stmt->execute(['c' => $codigo]);
    $fila = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($fila === false) {
      return null;
    }

    return [
      'codigo' => trim((string) $fila['Codigo']),
      'nombre' => trim((string) ($fila['Nombre'] ?? '')),
      'activo' => (int) ($fila['Baja'] ?? 0) === 0,
    ];
  }

  /**
   * Aseguradora que se propone para un documento nuevo: la del cliente, si no la de la tienda.
   * Una aseguradora inactiva no se propone (se pasa a la siguiente opción).
   *
   * @return array{codigo: ?string, nombre: ?string, origen: ?string}
   */
  public function propuesta(?string $cliente, ?string $empresa): array
  {
    $candidatos = [
      'cliente' => $this->codigoDeFicha('Clientes', 'Codigo', $cliente),
      'tienda' => $this->codigoDeFicha('Empresas_Ges', 'Codigo', $empresa),
    ];
    foreach ($candidatos as $origen => $codigo) {
      if ($codigo === null) {
        continue;
      }
      $aseguradora = $this->obtener($codigo);
      if ($aseguradora !== null && $aseguradora['activo']) {
        return ['codigo' => $aseguradora['codigo'], 'nombre' => $aseguradora['nombre'], 'origen' => $origen];
      }
    }

    return ['codigo' => null, 'nombre' => null, 'origen' => null];
  }

  /**
   * Comprueba que se puede asignar a un documento. Devuelve el código limpio o null si va vacío.
   *
   * @param ?string $actual Aseguradora que ya tiene el documento: se admite aunque esté inactiva.
   * @throws \InvalidArgumentException
   */
  public function validarAsignable(?string $codigo, ?string $actual = null): ?string
  {
    $codigo = trim((string) $codigo);
    if ($codigo === '') {
      return null;
    }
    $aseguradora = $this->obtener($codigo);
    if ($aseguradora === null) {
      throw new \InvalidArgumentException('La aseguradora indicada no existe');
    }
    if (!$aseguradora['activo'] && trim((string) $actual) !== $aseguradora['codigo']) {
      throw new \InvalidArgumentException('La aseguradora indicada esta inactiva');
    }

    return $aseguradora['codigo'];
  }

  /**
   * Aseguradora de un documento que se crea: la indicada (aunque sea ninguna) o, si el cuerpo no
   * dice nada, la propuesta por cliente y tienda.
   *
   * @param array<string, mixed> $body
   */
  public function paraAlta(array $body, ?string $cliente, ?string $empresa): ?string
  {
    if (array_key_exists('aseguradoraCodigo', $body)) {
      $codigo = $body['aseguradoraCodigo'] === null ? null : (string) $body['aseguradoraCodigo'];
      // Un documento que nace de otro (albarán desde pedido) conserva su aseguradora aunque se haya desactivado.
      return $this->validarAsignable($codigo, !empty($body['aseguradoraHeredada']) ? $codigo : null);
    }

    return $this->propuesta($cliente, $empresa)['codigo'];
  }

  /**
   * Cliente elegido en un documento: aseguradora propuesta y crédito (concedido, consumido y
   * disponible, con el mismo cálculo de riesgo de la ficha del cliente).
   *
   * @return array<string, mixed>
   */
  public function contextoCliente(string $cliente, string $empresa): array
  {
    $cliente = trim($cliente);
    $propuesta = $this->propuesta($cliente, $empresa);
    $credito = null;
    if ($cliente !== '') {
      $stmt = $this->pdo->prepare('SELECT ISNULL([LimiteCredito], 0) AS Limite FROM [Clientes] WHERE RTRIM([Codigo]) = :c');
      $stmt->execute(['c' => $cliente]);
      $limite = $stmt->fetchColumn();
      if ($limite !== false) {
        $limite = (float) $limite;
        $riesgo = (new ClientesRiesgoRepository($this->pdo))->calcular($cliente, $limite);
        $credito = [
          'concedido' => round($limite, 2),
          'consumido' => $riesgo['riesgoAcumulado'],
          // Si hay pedidos pendientes de servir, el riesgo comercial los suma al consumido.
          'consumidoComercial' => $riesgo['riesgoComercial'],
          // null = el cliente no tiene límite de crédito (concedido 0).
          'disponible' => $riesgo['riesgoPendiente'],
          'sinLimite' => $limite == 0.0,
        ];
      }
    }

    return [
      'cliente' => $cliente,
      'empresa' => trim($empresa),
      'aseguradora' => $propuesta,
      'credito' => $credito,
    ];
  }

  private function codigoDeFicha(string $tabla, string $pk, ?string $valor): ?string
  {
    $valor = trim((string) $valor);
    if ($valor === '') {
      return null;
    }
    try {
      $stmt = $this->pdo->prepare("SELECT [AseguradoraCodigo] FROM [{$tabla}] WHERE RTRIM([{$pk}]) = :k");
      $stmt->execute(['k' => $valor]);
      $codigo = trim((string) ($stmt->fetchColumn() ?: ''));
    } catch (\Throwable $e) {
      return null;
    }

    return $codigo === '' ? null : $codigo;
  }
}
