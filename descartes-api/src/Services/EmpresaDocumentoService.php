<?php

declare(strict_types=1);

namespace Descartes\Api\Services;

use InvalidArgumentException;
use PDO;

/**
 * Empresas que intervienen en un documento de venta.
 *
 * Un pedido lo crea la empresa A (`PedidosClientes.Empresa`, no cambia nunca), un albarán lo puede
 * emitir la empresa B (`AlbaranesVentasCab.Empresa`, con `EmpresaPedido` = A) y una factura la puede
 * emitir la empresa C (`Facturas.Empresa`). Cada documento conserva su empresa, su numeración y los
 * datos fiscales de su emisora. Este servicio valida que la emisora elegida es válida.
 */
final class EmpresaDocumentoService
{
  private PDO $pdo;

  public function __construct(PDO $pdo)
  {
    $this->pdo = $pdo;
  }

  /** @return array{codigo: string, nombre: string, activa: bool}|null */
  public function obtener(string $codigo): ?array
  {
    $codigo = trim($codigo);
    if ($codigo === '') {
      return null;
    }
    $st = $this->pdo->prepare(
      'SELECT RTRIM(Codigo) AS codigo, RTRIM(ISNULL(Nombre, \'\')) AS nombre, ISNULL(Baja, 0) AS baja
       FROM Empresas_Ges WHERE RTRIM(Codigo) = :c'
    );
    $st->execute(['c' => $codigo]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    $st->closeCursor();
    if ($row === false) {
      return null;
    }

    return [
      'codigo' => (string) $row['codigo'],
      'nombre' => (string) $row['nombre'],
      'activa' => (int) $row['baja'] === 0,
    ];
  }

  /**
   * La empresa emisora existe, está activa y el usuario puede trabajar en ella: la del pedido, la de
   * arqueo del puesto o una de las "tiendas extra" del usuario. Sin usuario en sesión (procesos
   * internos) solo se comprueba que exista y esté activa.
   *
   * @throws InvalidArgumentException
   */
  public function validarEmisora(string $emisora, string $empresaPedido = '', ?string $puesto = null, bool $comprobarPermiso = true): string
  {
    $emisora = trim($emisora);
    $info = $this->obtener($emisora);
    if ($info === null) {
      throw new InvalidArgumentException("La empresa emisora {$emisora} no existe");
    }
    if (!$info['activa']) {
      throw new InvalidArgumentException("La empresa emisora {$emisora} está dada de baja");
    }
    $empresaPedido = trim($empresaPedido);
    if ($empresaPedido !== '' && strcasecmp($empresaPedido, $info['codigo']) === 0) {
      return $info['codigo'];
    }
    $usuario = $comprobarPermiso ? trim((string) ($_SESSION['usuario']['codigo'] ?? '')) : '';
    if ($usuario !== '') {
      $permitidas = $this->empresasPermitidas($usuario, $puesto);
      if ($permitidas !== [] && !in_array(strtoupper($info['codigo']), $permitidas, true)) {
        throw new InvalidArgumentException("No tiene permiso para emitir documentos con la empresa {$info['codigo']}");
      }
    }

    return $info['codigo'];
  }

  /** @return list<string> códigos en mayúsculas; vacío = no se pudo determinar (no se restringe) */
  private function empresasPermitidas(string $usuario, ?string $puesto): array
  {
    $codigos = [];
    $puesto = trim((string) $puesto);
    try {
      if ($puesto !== '') {
        $st = $this->pdo->prepare('SELECT RTRIM(EmpresaArqueo) FROM Puestos WHERE RTRIM(Puesto) = :p');
        $st->execute(['p' => $puesto]);
        $codigos[] = trim((string) ($st->fetchColumn() ?: ''));
        $st->closeCursor();
      }
      $st = $this->pdo->prepare('SELECT RTRIM(TiendasExtra) FROM Usuarios_Ges WHERE RTRIM(Codigo) = :u');
      $st->execute(['u' => $usuario]);
      $extra = (string) ($st->fetchColumn() ?: '');
      $st->closeCursor();
    } catch (\Throwable) {
      return [];
    }
    foreach (preg_split('/[,;]+/', $extra) ?: [] as $c) {
      $codigos[] = trim($c);
    }
    $codigos = array_values(array_unique(array_map('strtoupper', array_filter($codigos, static fn ($c) => $c !== ''))));

    // Sin ninguna tienda configurada no hay con qué comparar: no se restringe.
    return $codigos;
  }

  /** El pedido existe en su empresa creadora. */
  public function existePedido(string $empresaPedido, int $pedido): bool
  {
    $st = $this->pdo->prepare('SELECT 1 FROM PedidosClientes WHERE RTRIM(Empresa) = :e AND Pedido = :p');
    $st->execute(['e' => trim($empresaPedido), 'p' => $pedido]);
    $existe = $st->fetchColumn() !== false;
    $st->closeCursor();

    return $existe;
  }
}
