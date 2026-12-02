<?php

declare(strict_types=1);

namespace Descartes\Api\Services\Tpv;

use Descartes\Api\Services\Restaurante\RestauranteSkin;
use Descartes\Api\Services\Ventas\ArqueoService;
use PDO;

/**
 * Contexto de caja TPV (006 US1): puesto, tienda, sesión, teclado.
 */
final class TpvContextoService
{
  private PDO $pdo;
  private ArqueoService $arqueo;

  public function __construct(PDO $pdo, ArqueoService $arqueo)
  {
    $this->pdo = $pdo;
    $this->arqueo = $arqueo;
  }

  /**
   * @return array<string, mixed>
   */
  public function resolver(string $empresa, string $puesto): array
  {
    $empresa = trim($empresa);
    $puesto = trim($puesto);
    if ($empresa === '' || $puesto === '') {
      throw new \InvalidArgumentException('Empresa y puesto son obligatorios');
    }

    $stmt = $this->pdo->prepare(
      'SELECT Puesto, NivelBar, Teclado, Tarifa, ImpresoraTickets, ImpresoraTicketsF,
              Datafono, TerminalDatafono
       FROM Puestos WHERE RTRIM(Puesto) = :p'
    );
    $stmt->execute(['p' => $puesto]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
      throw new \InvalidArgumentException("No existe el puesto {$puesto}");
    }

    // Legacy (frmVenta): la plantilla táctil es Puestos.NivelBar con Format(n, "000").
    // Puestos.Teclado es el teclado físico (tabla Teclados); solo se usa si NivelBar está vacío.
    $nivelBar = trim((string) ($row['NivelBar'] ?? ''));
    $tecladoCodigo = ctype_digit($nivelBar) ? (int) $nivelBar : 0;
    if ($tecladoCodigo <= 0) {
      $tecladoCodigo = (int) ($row['Teclado'] ?? 0);
    }
    if ($tecladoCodigo <= 0) {
      throw new \InvalidArgumentException(
        "El puesto {$puesto} no tiene teclado táctil asignado. Indique el teclado (p. ej. 001) en "
          . 'Mantenimiento → Puestos → Datos Generales → Asignación.'
      );
    }

    $tecladoGeneral = str_pad((string) $tecladoCodigo, 3, '0', STR_PAD_LEFT);
    $ctxSesion = $this->arqueo->asegurarSesionPuesto($puesto, $empresa);

    $impresora = trim((string) ($row['ImpresoraTickets'] ?? ''));
    if ($impresora === '') {
      $impresora = trim((string) ($row['ImpresoraTicketsF'] ?? ''));
    }

    return [
      'empresa' => $ctxSesion['empresa'] !== '' ? $ctxSesion['empresa'] : $empresa,
      'puesto' => $puesto,
      'sesion' => (int) $ctxSesion['sesion'],
      'tecladoCodigo' => $tecladoCodigo,
      'tecladoGeneral' => $tecladoGeneral,
      'tarifa' => (int) ($row['Tarifa'] ?? 0),
      'impresoraTickets' => $impresora !== '' ? $impresora : null,
      'formatoTickets' => null,
      'datafono' => trim((string) ($row['Datafono'] ?? '')) ?: null,
      'terminalDatafono' => trim((string) ($row['TerminalDatafono'] ?? '')) ?: null,
      'vendedor' => $this->vendedorDelPuesto($puesto),
      'clienteRapido' => 'ZZZZZZZZZ',
      'formasPago' => $this->formasPagoContado(),
      'pedirComensal' => $this->pedirComensal($empresa),
      'restSkin' => RestauranteSkin::de($this->pdo, $empresa),
    ];
  }

  /** Parámetro de la tienda: pedir el comensal de cada producto de la cuenta del restaurante. */
  private function pedirComensal(string $empresa): bool
  {
    try {
      $st = $this->pdo->prepare('SELECT IFNULL(RestPedirComensal, 0) FROM Empresas_Ges WHERE Codigo = :empresa');
      $st->execute(['empresa' => $empresa]);
      return (int) $st->fetchColumn() === 1;
    } catch (\Throwable) {
      // Sin la columna (esquema sin migrar) el parámetro queda apagado.
      return false;
    }
  }

  private function vendedorDelPuesto(string $puesto): ?string
  {
    try {
      $stmt = $this->pdo->prepare(
        'SELECT RTRIM(Trabajador) FROM Puestos WHERE RTRIM(Puesto) = :p'
      );
      $stmt->execute(['p' => $puesto]);
      $codigo = trim((string) ($stmt->fetchColumn() ?: ''));
      if ($codigo !== '') {
        return $codigo;
      }
    } catch (\Throwable $e) {
      /* columna Trabajador puede no existir */
    }
    $usuario = trim((string) ($_SESSION['usuario']['codigo'] ?? ''));
    if ($usuario === '') {
      return null;
    }
    try {
      $stmt = $this->pdo->prepare(
        'SELECT TOP 1 RTRIM(Codigo) FROM Vendedores
         WHERE RTRIM(Usuario) = :u AND ISNULL(Baja, 0) = 0
         ORDER BY CASE WHEN RTRIM(Codigo) = :mismo THEN 0 ELSE 1 END, Codigo'
      );
      $stmt->execute(['u' => $usuario, 'mismo' => $usuario]);
      $codigo = trim((string) ($stmt->fetchColumn() ?: ''));
      return $codigo !== '' ? $codigo : null;
    } catch (\Throwable $e) {
      return null;
    }
  }

  /**
   * Formas de pago de contado (legacy FrmVenta: CobroDeArqueo).
   * Van en el contexto para que la caja no dependa del permiso de mantenimiento.
   *
   * @return list<array<string, mixed>>
   */
  private function formasPagoContado(): array
  {
    $stmt = $this->pdo->query(
      'SELECT Codigo, Descripcion, Abreviacion, AbrirCajon, CopiasTicket,
              Datafono, ChipAcumuladoMenu, EMV, Agrupacion, Vales
       FROM FormasPago
       WHERE ISNULL(CobroDeArqueo, 0) = 1 AND ISNULL(Baja, 0) = 0
       ORDER BY ISNULL(OrdenAparicionVenta, 999), Codigo'
    );

    $items = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
      $codigo = trim((string) ($row['Codigo'] ?? ''));
      if ($codigo === '') {
        continue;
      }
      $esVale = (int) ($row['Vales'] ?? 0) !== 0;
      $etiqueta = trim((string) ($row['Abreviacion'] ?? ''));
      // Una abreviatura numérica (p. ej. "1") no se reconoce en el botón del TPV.
      if ($etiqueta === '' || $esVale || preg_match('/^\d+$/', $etiqueta) === 1) {
        $etiqueta = trim((string) ($row['Descripcion'] ?? $codigo));
      }
      $items[] = [
        'codigo' => $codigo,
        'descripcion' => trim((string) ($row['Descripcion'] ?? $codigo)),
        'etiqueta' => $etiqueta,
        'abrirCajon' => (int) ($row['AbrirCajon'] ?? 0) === 1,
        'copiasTicket' => (int) ($row['CopiasTicket'] ?? 0),
        'datafono' => (int) ($row['Datafono'] ?? 0) !== 0,
        // Legacy: Datafono clasifica el pago como tarjeta; ChipAcumuladoMenu
        // distingue el terminal integrado del externo.
        'chipAcumuladoMenu' => (int) ($row['ChipAcumuladoMenu'] ?? 0) !== 0,
        'emv' => (int) ($row['EMV'] ?? 0) !== 0,
        'agrupacion' => (int) ($row['Agrupacion'] ?? 0),
        'vales' => (int) ($row['Vales'] ?? 0) !== 0,
      ];
    }

    return $items;
  }
}
