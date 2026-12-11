<?php

declare(strict_types=1);

namespace Descartes\Api\Services\Restaurante;

use Descartes\Api\Services\Ventas\VentaConsultaService;
use Descartes\Api\Services\Ventas\VentaEscrituraService;
use PDO;

/**
 * Cobro de una parte de la cuenta de una mesa (un comensal) sin cerrar el resto.
 *
 * Las líneas elegidas pasan a un ticket nuevo, que se cierra con el mismo `finalizar` que
 * cualquier venta (formas de pago, vales, fidelización, arqueo y numeración). La cuenta de la
 * mesa sigue abierta con las líneas que quedan. Si algo falla antes de cerrar el ticket nuevo,
 * las líneas vuelven a la cuenta y el ticket nuevo se borra: no se pierde ninguna línea.
 */
final class RestauranteDivisionService
{
  private const CLIENTE_RAPIDO = 'ZZZZZZZZZ';
  /** Artículo de las líneas de comentario del ticket («ENTRANTES»): no son productos. */
  private const ARTICULO_MENSAJE = 'NO';

  private PDO $pdo;
  private VentaConsultaService $consulta;
  private VentaEscrituraService $escritura;

  public function __construct(PDO $pdo, VentaConsultaService $consulta, VentaEscrituraService $escritura)
  {
    $this->pdo = $pdo;
    $this->consulta = $consulta;
    $this->escritura = $escritura;
  }

  /**
   * @param list<int|string> $nroLins líneas (de la cuenta) que se cobran en este ticket
   * @param array<string, mixed> $cierre cuerpo del cierre, igual que el de finalizar una venta:
   *   tipo (T o F), fpago1, y opcionalmente valeCodigo, fpago2, impFpago1 y huellaBase
   * @return array{cerrada: array<string, mixed>, cuenta: array<string, mixed>}
   */
  public function cobrarComensal(string $empresa, string $tipo, int $albaran, array $nroLins, array $cierre): array
  {
    $empresa = trim($empresa);
    $tipo = trim($tipo) !== '' ? trim($tipo) : 'A';
    if ($empresa === '' || $albaran <= 0) {
      throw new \InvalidArgumentException('Cuenta no válida');
    }
    $opcion = strtoupper(substr(trim((string) ($cierre['tipo'] ?? '')), 0, 1));
    if (!in_array($opcion, ['T', 'F'], true)) {
      throw new \InvalidArgumentException('Seleccione ticket o factura');
    }
    $pedidas = [];
    foreach ($nroLins as $n) {
      $n = (int) $n;
      if ($n > 0) {
        $pedidas[$n] = $n;
      }
    }
    $pedidas = array_values($pedidas);
    if ($pedidas === []) {
      throw new \InvalidArgumentException('Indique las líneas del comensal que se cobra');
    }

    $orig = $this->consulta->obtenerFicha($empresa, $tipo, $albaran);
    if ($orig === null) {
      throw new \RuntimeException('La cuenta no existe', 404);
    }
    if (!$this->cuentaAbierta($orig)) {
      throw new \RuntimeException('La cuenta ya no está abierta', 409);
    }

    [$mover, $quedan] = $this->repartir((array) ($orig['lineas'] ?? []), $pedidas);
    if (!$this->hayProductos($quedan)) {
      throw new \InvalidArgumentException(
        'Estas son todas las líneas de la cuenta: use el cobro normal de la cuenta completa'
      );
    }

    $tenia = $this->tieneClienteReal($orig);
    $nuevo = $this->escritura->crear($this->cabeceraTicketNuevo($empresa, $orig, $mover));
    $albNuevo = (int) ($nuevo['albaran'] ?? 0);
    if ($albNuevo <= 0) {
      throw new \RuntimeException('No se pudo crear el ticket del comensal');
    }

    $origenTocado = false;
    try {
      // El cliente asignado se va con el ticket que se cobra: la cuenta restante queda sin cliente.
      $cuerpo = ['lineas' => $quedan];
      if ($tenia) {
        $cuerpo += $this->clienteVacio();
      }
      $huella = trim((string) ($cierre['huellaBase'] ?? ''));
      if ($huella !== '') {
        $cuerpo['huellaBase'] = $huella;
      }
      $this->escritura->actualizar($empresa, $tipo, $albaran, $cuerpo);
      $origenTocado = true;

      $cerrada = $this->cerrarTicket($empresa, $albNuevo, $cierre);
    } catch (\Throwable $e) {
      $this->deshacer($empresa, $tipo, $albaran, $orig, $albNuevo, $origenTocado);
      throw $e;
    }

    $this->anotarMesa($empresa, $albNuevo, $orig);

    $final = $this->consulta->obtenerFicha($empresa, 'A', $albNuevo) ?? $cerrada;
    $cuenta = $this->consulta->obtenerFicha($empresa, $tipo, $albaran) ?? $orig;
    return ['cerrada' => $final, 'cuenta' => $cuenta];
  }

  /**
   * Cierra el ticket nuevo. Si `finalizar` falla pero el ticket ya quedó cerrado (un paso posterior
   * a la confirmación), se da por cobrado: borrarlo o devolver sus líneas sería peor.
   *
   * @param array<string, mixed> $cierre
   * @return array<string, mixed>
   */
  private function cerrarTicket(string $empresa, int $albNuevo, array $cierre): array
  {
    try {
      return $this->escritura->finalizar($empresa, 'A', $albNuevo, $cierre);
    } catch (\Throwable $e) {
      $estado = $this->consulta->obtenerFicha($empresa, 'A', $albNuevo);
      if ($estado !== null && ($this->escritura->esTicketCerrado($estado) || $this->escritura->estaBloqueado($estado))) {
        error_log('[restaurante] El ticket ' . $albNuevo . ' quedó cerrado aunque finalizar avisó: ' . $e->getMessage());
        return $estado;
      }
      throw $e;
    }
  }

  /**
   * Devuelve las líneas a la cuenta de la mesa y borra el ticket nuevo.
   *
   * @param array<string, mixed> $orig cuenta tal como estaba antes de dividirla
   */
  private function deshacer(string $empresa, string $tipo, int $albaran, array $orig, int $albNuevo, bool $origenTocado): void
  {
    try {
      if ($origenTocado) {
        $restaurar = ['lineas' => array_values((array) ($orig['lineas'] ?? []))];
        if ($this->tieneClienteReal($orig)) {
          $restaurar['cliente'] = $orig['cliente'];
          $restaurar['razonSocial'] = (string) ($orig['razonSocial'] ?? '');
          $restaurar['razonSocial2'] = (string) ($orig['razonSocial2'] ?? '');
          $restaurar['nif'] = (string) ($orig['nif'] ?? '');
          $restaurar['telefono'] = (string) ($orig['telefono'] ?? '');
          $restaurar['email'] = (string) ($orig['email'] ?? '');
        }
        $this->escritura->actualizar($empresa, $tipo, $albaran, $restaurar);
      }
      $this->escritura->eliminar($empresa, 'A', $albNuevo);
    } catch (\Throwable $e) {
      error_log(
        '[restaurante] No se pudo deshacer la división de la cuenta ' . $albaran
        . ' (ticket ' . $albNuevo . '): ' . $e->getMessage()
      );
    }
  }

  /**
   * Reparte las líneas: las pedidas (solo productos) van al ticket nuevo; el resto, incluidos los
   * mensajes del ticket, se queda en la cuenta con su número de línea.
   *
   * @param list<array<string, mixed>> $lineas
   * @param list<int> $pedidas
   * @return array{0: list<array<string, mixed>>, 1: list<array<string, mixed>>}
   */
  private function repartir(array $lineas, array $pedidas): array
  {
    $mover = [];
    $quedan = [];
    $halladas = [];
    foreach ($lineas as $l) {
      $nro = (int) ($l['nroLin'] ?? 0);
      if (!$this->esMensaje($l) && in_array($nro, $pedidas, true)) {
        $halladas[$nro] = true;
        $copia = $l;
        // Número nuevo en el ticket nuevo: el de la cuenta pertenece a sus comandas de cocina.
        $copia['nroLin'] = 0;
        $mover[] = $copia;
      } else {
        $quedan[] = $l;
      }
    }
    if (count($halladas) !== count($pedidas)) {
      throw new \RuntimeException('Alguna línea ya no está en la cuenta: vuelva a abrirla', 409);
    }
    return [$mover, $quedan];
  }

  /** @param list<array<string, mixed>> $lineas */
  private function hayProductos(array $lineas): bool
  {
    foreach ($lineas as $l) {
      if (!$this->esMensaje($l) && trim((string) ($l['articulo'] ?? '')) !== '') {
        return true;
      }
    }
    return false;
  }

  /** @param array<string, mixed> $l */
  private function esMensaje(array $l): bool
  {
    return strtoupper(trim((string) ($l['articulo'] ?? ''))) === self::ARTICULO_MENSAJE;
  }

  /** @param array<string, mixed> $cab */
  private function cuentaAbierta(array $cab): bool
  {
    return strtoupper(trim((string) ($cab['facturaTipo'] ?? ''))) === 'R'
      && strtoupper(trim((string) ($cab['estado'] ?? ''))) === 'B'
      && (int) ($cab['factura'] ?? 0) === 0
      && (int) ($cab['sesion'] ?? 0) === 0;
  }

  /** @param array<string, mixed> $cab */
  private function tieneClienteReal(array $cab): bool
  {
    $c = trim((string) ($cab['cliente'] ?? ''));
    return $c !== '' && strcasecmp($c, self::CLIENTE_RAPIDO) !== 0;
  }

  /** @return array<string, string> */
  private function clienteVacio(): array
  {
    return [
      'cliente' => self::CLIENTE_RAPIDO,
      'razonSocial' => '',
      'razonSocial2' => '',
      'nif' => '',
      'telefono' => '',
      'email' => '',
    ];
  }

  /**
   * Cabecera del ticket del comensal: la de la cuenta, sin mesa (Mesa = 0) para que el mapa no
   * lo vea como otra cuenta de la mesa mientras se cierra.
   *
   * @param array<string, mixed> $orig
   * @param list<array<string, mixed>> $lineas
   * @return array<string, mixed>
   */
  private function cabeceraTicketNuevo(string $empresa, array $orig, array $lineas): array
  {
    $pjeIva1 = (float) ($orig['pjeIva1'] ?? 0);
    $formas = (array) ($orig['formasPago'] ?? []);
    return [
      'empresa' => $empresa,
      'puesto' => $orig['puesto'] ?? '',
      'cliente' => $orig['cliente'] ?? self::CLIENTE_RAPIDO,
      'razonSocial' => $orig['razonSocial'] ?? '',
      'razonSocial2' => $orig['razonSocial2'] ?? '',
      'nif' => $orig['nif'] ?? '',
      'vendedor' => $orig['vendedor'] ?? null,
      'vendedorApertura' => $orig['vendedor'] ?? null,
      'representante' => $orig['representante'] ?? ' ',
      'transporte' => $orig['transporte'] ?? ' ',
      'direccionEnvio' => $orig['direccionEnvio'] ?? '',
      'poblacionEnvio' => $orig['poblacionEnvio'] ?? '',
      'codigoPostalEnvio' => $orig['codigoPostalEnvio'] ?? '',
      'provinciaEnvio' => $orig['provinciaEnvio'] ?? '',
      'paisEnvio' => $orig['paisEnvio'] ?? '',
      'telefono' => $orig['telefono'] ?? '',
      'telefono2' => $orig['telefono2'] ?? '',
      'fax' => $orig['fax'] ?? '',
      'email' => $orig['email'] ?? '',
      'almacen' => $orig['almacen'] ?? null,
      'sujetoPasivo' => !empty($orig['sujetoPasivo']),
      'portes' => $orig['portes'] ?? null,
      'pjeIva1' => $pjeIva1 > 0 ? $pjeIva1 : 21,
      'fpago1' => $formas[0]['codigo'] ?? ' ',
      'tarifa' => $orig['tarifa'] ?? 0,
      'facturaTipo' => 'R',
      'empresaFacturacion' => $empresa,
      'actividad' => 0,
      'agente' => ' ',
      'lineas' => $lineas,
    ];
  }

  /**
   * Una vez cobrado, el ticket del comensal recuerda la mesa y los comensales de la cuenta
   * (informes y tickets). Ya no figura como cuenta abierta, así que no afecta al mapa.
   *
   * @param array<string, mixed> $orig
   */
  private function anotarMesa(string $empresa, int $albNuevo, array $orig): void
  {
    $mesa = (int) ($orig['mesa'] ?? 0);
    if ($mesa <= 0) {
      return;
    }
    try {
      $this->pdo->prepare(
        'UPDATE AlbaranesVentasCab SET Mesa = :mesa, Cubiertos = :cubiertos
         WHERE Empresa = :empresa AND Tipo = \'A\' AND Albaran = :albaran'
      )->execute([
        'mesa' => $mesa,
        'cubiertos' => (int) ($orig['cubiertos'] ?? 0) > 0 ? (int) $orig['cubiertos'] : null,
        'empresa' => $empresa,
        'albaran' => $albNuevo,
      ]);
    } catch (\Throwable $e) {
      error_log('[restaurante] No se pudo anotar la mesa en el ticket ' . $albNuevo . ': ' . $e->getMessage());
    }
  }
}
