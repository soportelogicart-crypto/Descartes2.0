<?php

declare(strict_types=1);

namespace Descartes\Api\Services\Ventas;

use Descartes\Api\Database\SqlPagination;
use Descartes\Api\Config\Database;
use Descartes\Api\Services\AseguradoraService;
use Descartes\Api\Services\EmpresaDocumentoService;
use Descartes\Api\Services\Instalacion\MejorasGestionSchema;
use PDO;

final class PedidoClienteService
{
  private PDO $pdo;
  private ?VentaEscrituraService $ventas;
  private ?PagoACuentaPedidoService $pagos;

  public function __construct(
    PDO $pdo,
    ?VentaEscrituraService $ventas = null,
    ?PagoACuentaPedidoService $pagos = null
  ) {
    $this->pdo = $pdo;
    $this->ventas = $ventas;
    $this->pagos = $pagos;
    try {
      MejorasGestionSchema::asegurar($pdo);
    } catch (\Throwable $e) {
      // El listado sigue con el esquema que ya había.
    }
  }

  /** @param array<string, mixed> $query */
  public function listar(array $query): array
  {
    $page = max(1, (int) ($query['page'] ?? 1));
    $pageSize = min(500, max(1, (int) ($query['pageSize'] ?? 50)));
    $offset = ($page - 1) * $pageSize;

    $where = ['1=1'];
    $params = [];
    if (!empty($query['estado'])) {
      $where[] = 'p.Estado = :estado';
      $params['estado'] = $query['estado'];
    }
    if (!empty($query['cliente'])) {
      $where[] = '(p.Cliente LIKE :cliente OR p.RazonSocial LIKE :clienteNom OR p.NIF LIKE :clienteNif)';
      $params['cliente'] = '%' . $query['cliente'] . '%';
      $params['clienteNom'] = '%' . $query['cliente'] . '%';
      $params['clienteNif'] = '%' . $query['cliente'] . '%';
    }
    if ($this->fechaIsoValida($query['fechaDesde'] ?? null)) {
      $where[] = 'p.Fecha >= CONVERT(datetime, :fechaDesde, 120)';
      $params['fechaDesde'] = substr((string) $query['fechaDesde'], 0, 10) . ' 00:00:00';
    }
    if ($this->fechaIsoValida($query['fechaHasta'] ?? null)) {
      $where[] = 'p.Fecha <= CONVERT(datetime, :fechaHasta, 120)';
      $params['fechaHasta'] = substr((string) $query['fechaHasta'], 0, 10) . ' 23:59:59';
    }
    if (!empty($query['empresa'])) {
      $where[] = 'p.Empresa = :empresa';
      $params['empresa'] = $query['empresa'];
    }
    if (!empty($query['puesto'])) {
      $where[] = 'p.Puesto = :puesto';
      $params['puesto'] = $query['puesto'];
    }
    if (!empty($query['vendedor'])) {
      $where[] = 'p.Vendedor = :vendedor';
      $params['vendedor'] = $query['vendedor'];
    }
    // situacion UI: abierto = Actualizado=0/false; cerrado = Actualizado<>0
    $situacion = strtolower(trim((string) ($query['situacion'] ?? '')));
    if ($situacion === 'abierto' || $situacion === 'a') {
      $where[] = '(p.Actualizado = 0 OR p.Actualizado IS NULL)';
    } elseif ($situacion === 'cerrado' || $situacion === 'c') {
      $where[] = 'p.Actualizado <> 0';
    }
    $texto = trim((string) ($query['texto'] ?? ''));
    if ($texto !== '') {
      $where[] = '(p.SuPedido LIKE :texto OR ISNULL(p.Observaciones, \'\') LIKE :textoObs OR ISNULL(p.Referencia1, \'\') LIKE :textoRef)';
      $like = '%' . $texto . '%';
      $params['texto'] = $like;
      $params['textoObs'] = $like;
      $params['textoRef'] = $like;
    }
    // Referencia del cliente (SuPedido): búsqueda parcial.
    $referencia = trim((string) ($query['referencia'] ?? ''));
    if ($referencia !== '') {
      $where[] = 'p.SuPedido LIKE :referenciaCliente';
      $params['referenciaCliente'] = '%' . $referencia . '%';
    }
    $cp = trim((string) ($query['codigoPostal'] ?? ''));
    if ($cp !== '') {
      $where[] = 'p.CodigoPostalEnvio LIKE :cp';
      $params['cp'] = '%' . $cp . '%';
    }
    if (!empty($query['pendientes'])) {
      $where[] = 'EXISTS (
        SELECT 1 FROM PedidosClientesLin l
        WHERE l.Empresa = p.Empresa AND l.Pedido = p.Pedido
          AND ISNULL(l.CantidadPedida, 0) > ISNULL(l.CantidadServida, 0) + 0.0001
      )';
    }

    $sqlWhere = implode(' AND ', $where);
    $countStmt = $this->pdo->prepare("SELECT COUNT(*) FROM PedidosClientes p WHERE {$sqlWhere}");
    try {
      $countStmt->execute($params);
    } catch (\Throwable $e) {
      // Fallback sin filtro Actualizado / NIF si el esquema no lo admite.
      $where = array_values(array_filter(
        $where,
        static fn ($w) => !str_contains($w, 'Actualizado')
          && !str_contains($w, 'NIF')
          && !str_contains($w, 'Referencia1')
          && !str_contains($w, 'Observaciones')
          && !str_contains($w, 'CodigoPostalEnvio')
      ));
      unset($params['clienteNif'], $params['texto'], $params['textoObs'], $params['textoRef'], $params['cp']);
      $sqlWhere = implode(' AND ', $where);
      $countStmt = $this->pdo->prepare("SELECT COUNT(*) FROM PedidosClientes p WHERE {$sqlWhere}");
      $countStmt->execute($params);
    }
    $total = (int) $countStmt->fetchColumn();

    $innerSql = "SELECT p.Empresa, p.Pedido, p.Cliente, p.RazonSocial, p.NIF, p.Fecha, p.Estado, p.Situacion,
                   p.Impreso, p.Importe, p.Actualizado, p.Puesto, p.Vendedor, p.SuPedido, p.CodigoPostalEnvio
            FROM PedidosClientes p
            WHERE {$sqlWhere}";
    $orderBy = 'p.Fecha DESC, p.Pedido DESC';
    $sql = SqlPagination::wrap($innerSql, $orderBy, $offset, $pageSize);
    $stmt = $this->pdo->prepare($sql);
    foreach ($params as $k => $v) {
      $stmt->bindValue(':' . $k, $v);
    }
    SqlPagination::bind($stmt, $offset, $pageSize);
    try {
      $stmt->execute();
    } catch (\Throwable $e) {
      $innerSql = "SELECT p.Empresa, p.Pedido, p.Cliente, p.RazonSocial, p.Fecha, p.Estado, p.Situacion,
                     p.Impreso, p.Importe
              FROM PedidosClientes p
              WHERE {$sqlWhere}";
      $sql = SqlPagination::wrap($innerSql, $orderBy, $offset, $pageSize);
      $stmt = $this->pdo->prepare($sql);
      foreach ($params as $k => $v) {
        $stmt->bindValue(':' . $k, $v);
      }
      SqlPagination::bind($stmt, $offset, $pageSize);
      $stmt->execute();
    }

    $items = [];
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
      $items[] = $this->mapResumen($row);
    }

    return [
      'items' => $items,
      'total' => $total,
      'page' => $page,
      'pageSize' => $pageSize,
    ];
  }

  public function obtener(string $empresa, int $pedido): ?array
  {
    $cab = $this->obtenerCabRaw($empresa, $pedido);
    if ($cab === null) {
      return null;
    }

    $lineas = [];
    try {
      $linStmt = $this->pdo->prepare(
        'SELECT NroLin, Articulo, Descripcion, CantidadPedida, CantidadServida, CantidadaServir,
                Precio, PjeDto, Importe, PjeIva, PjeRec, Zona, LoteVenta, Anotacion, Transportista
         FROM PedidosClientesLin
         WHERE Empresa = :empresa AND Pedido = :pedido
         ORDER BY NroLin'
      );
      $linStmt->execute(['empresa' => $empresa, 'pedido' => $pedido]);
    } catch (\Throwable $e) {
      $linStmt = $this->pdo->prepare(
        'SELECT NroLin, Articulo, Descripcion, CantidadPedida, CantidadServida, CantidadaServir, Precio, Importe
         FROM PedidosClientesLin
         WHERE Empresa = :empresa AND Pedido = :pedido
         ORDER BY NroLin'
      );
      try {
        $linStmt->execute(['empresa' => $empresa, 'pedido' => $pedido]);
      } catch (\Throwable $e2) {
        $linStmt = $this->pdo->prepare(
          'SELECT NroLin, Articulo, CantidadPedida, CantidadServida, CantidadaServir, Precio, Importe
           FROM PedidosClientesLin
           WHERE Empresa = :empresa AND Pedido = :pedido
           ORDER BY NroLin'
        );
        $linStmt->execute(['empresa' => $empresa, 'pedido' => $pedido]);
      }
    }
    while ($lin = $linStmt->fetch(PDO::FETCH_ASSOC)) {
      $lineas[] = $this->mapLinea($lin);
    }
    $this->anexarPrecioTarifa($lineas);

    $detalle = $this->mapResumen($cab);
    $detalle['nif'] = isset($cab['NIF']) ? trim((string) $cab['NIF']) : null;
    $detalle['transporte'] = isset($cab['Transporte']) ? trim((string) $cab['Transporte']) : null;
    $detalle['direccionEnvio'] = isset($cab['DireccionEnvio']) ? trim((string) $cab['DireccionEnvio']) : null;
    $detalle['poblacionEnvio'] = isset($cab['PoblacionEnvio']) ? trim((string) $cab['PoblacionEnvio']) : null;
    $detalle['codigoPostalEnvio'] = isset($cab['CodigoPostalEnvio']) ? trim((string) $cab['CodigoPostalEnvio']) : null;
    $detalle['provinciaEnvio'] = isset($cab['ProvinciaEnvio']) ? trim((string) $cab['ProvinciaEnvio']) : null;
    $detalle['paisEnvio'] = isset($cab['PaisEnvio']) ? trim((string) $cab['PaisEnvio']) : null;
    $detalle['email'] = isset($cab['Email']) ? trim((string) $cab['Email']) : null;
    $detalle['suPedido'] = isset($cab['SuPedido']) ? trim((string) $cab['SuPedido']) : null;
    $detalle['observaciones'] = isset($cab['Observaciones']) ? (string) $cab['Observaciones'] : null;
    $this->anexarComisiones($detalle, $cab);
    $detalle['marcaEtiqueta'] = trim((string) ($this->cabCampo($cab, 'MarcaEtiqueta') ?? ''));
    $detalle['fechaPrevista'] = isset($cab['FechaPrevista']) && $cab['FechaPrevista']
      ? date('c', strtotime((string) $cab['FechaPrevista']))
      : null;
    $detalle['importeBase1'] = (float) ($cab['ImporteBase1'] ?? 0);
    $detalle['importeIva1'] = (float) ($cab['ImporteIva1'] ?? 0);
    $detalle['pjeIva1'] = (float) ($cab['PjeIva1'] ?? 0);
    $detalle['importePreparacion'] = (float) ($cab['ImportePreparacion'] ?? 0);
    $aseguradora = trim((string) ($cab['AseguradoraCodigo'] ?? ''));
    $detalle['aseguradoraCodigo'] = $aseguradora !== '' ? $aseguradora : null;
    $detalle['aseguradoraNombre'] = $aseguradora !== ''
      ? ((new AseguradoraService($this->pdo))->obtener($aseguradora)['nombre'] ?? null)
      : null;
    $detalle['pedidosWeb'] = !empty($cab['PedidosWeb']);
    $detalle['lineas'] = $lineas;
    $detalle['editable'] = $this->esEditable($cab);
    $detalle['convertible'] = $this->esEditable($cab) && $this->hayCantidadAServir($lineas);

    $ventaStmt = $this->pdo->prepare(
      'SELECT TOP 1 Empresa, Tipo, Albaran FROM AlbaranesVentasCab
       WHERE Pedido = :pedido
         AND (RTRIM(EmpresaPedido) = :empresa OR (ISNULL(RTRIM(EmpresaPedido), \'\') = \'\' AND RTRIM(Empresa) = :empresa2))
       ORDER BY Fecha DESC'
    );
    try {
      $ventaStmt->execute(['empresa' => $empresa, 'empresa2' => $empresa, 'pedido' => $pedido]);
    } catch (\Throwable) {
      // Esquema antiguo sin EmpresaPedido: solo albaranes de la misma empresa.
      $ventaStmt = $this->pdo->prepare(
        'SELECT TOP 1 Empresa, Tipo, Albaran FROM AlbaranesVentasCab
         WHERE Empresa = :empresa AND Pedido = :pedido ORDER BY Fecha DESC'
      );
      $ventaStmt->execute(['empresa' => $empresa, 'pedido' => $pedido]);
    }
    $venta = $ventaStmt->fetch(PDO::FETCH_ASSOC);
    $detalle['ventaAsociada'] = $venta
      ? ['empresa' => trim((string) $venta['Empresa']), 'tipo' => (string) $venta['Tipo'], 'albaran' => (int) $venta['Albaran']]
      : null;
    $pagoACuenta = $this->totalPagosACuenta($empresa, $pedido);
    $detalle['pagoACuenta'] = $pagoACuenta;
    $detalle['pendienteCobro'] = round(max(0, (float) $detalle['importe'] - $pagoACuenta), 2);

    return $detalle;
  }

  /** @param array<string, mixed> $body */
  public function crear(array $body): array
  {
    $empresa = trim((string) ($body['empresa'] ?? ''));
    $cliente = trim((string) ($body['cliente'] ?? ''));
    $lineas = $body['lineas'] ?? [];
    if ($empresa === '' || $cliente === '') {
      throw new \InvalidArgumentException('Empresa y cliente son obligatorios');
    }
    if (!is_array($lineas)) {
      throw new \InvalidArgumentException('Lineas invalidas');
    }

    $pedidoReservado = (int) ($body['pedido'] ?? 0);
    $puesto = isset($body['puesto']) ? trim((string) $body['puesto']) : null;
    if ($puesto === '') {
      $puesto = null;
    }

    $importeTotal = 0.0;
    foreach ($lineas as $lin) {
      if (!is_array($lin)) {
        continue;
      }
      $cant = (float) ($lin['cantidadPedida'] ?? 0);
      $precio = (float) ($lin['precio'] ?? 0);
      $pjeDto = (float) ($lin['pjeDto'] ?? 0);
      $importeTotal += $cant * $precio * (1 - $pjeDto / 100);
    }
    $importeTotal = round($importeTotal, 2);

    $razon = trim((string) ($body['razonSocial'] ?? '')) ?: $this->razonSocialCliente($cliente);
    $nif = trim((string) ($body['nif'] ?? '')) ?: $this->campoCliente($cliente, 'NIF');

    $this->pdo->beginTransaction();
    try {
      if ($pedidoReservado > 0) {
        $pedido = $pedidoReservado;
      } else {
        try {
          $reserva = $this->reservarPedido($empresa, $puesto);
          $pedido = (int) $reserva['pedido'];
          if ($puesto === null && !empty($reserva['puesto'])) {
            $puesto = $reserva['puesto'];
          }
          if (empty($body['vendedor']) && !empty($reserva['vendedor'])) {
            $body['vendedor'] = $reserva['vendedor'];
          }
        } catch (\Throwable $e) {
          $st = $this->pdo->prepare(
            'SELECT ISNULL(MAX(Pedido), 0) + 1 FROM PedidosClientes WHERE Empresa = :empresa'
          );
          $st->execute(['empresa' => $empresa]);
          $pedido = (int) $st->fetchColumn();
        }
      }

      $params = [
        'empresa' => $empresa,
        'pedido' => $pedido,
        'cliente' => $cliente,
        'razon' => $razon,
        'nif' => $nif !== '' ? $nif : null,
        'puesto' => $puesto,
        'vendedor' => $body['vendedor'] ?? null,
        'importe' => $importeTotal,
        'estado' => $body['estado'] ?? 'P',
        'situacion' => $body['situacion'] ?? 'A',
        'suPedido' => $this->referenciaCliente($body['suPedido'] ?? ''),
        'observaciones' => $body['observaciones'] ?? null,
        'email' => isset($body['email']) ? trim((string) $body['email']) : null,
        'transporte' => isset($body['transporte']) ? trim((string) $body['transporte']) : null,
        'direccion' => isset($body['direccionEnvio']) ? trim((string) $body['direccionEnvio']) : null,
        'poblacion' => isset($body['poblacionEnvio']) ? trim((string) $body['poblacionEnvio']) : null,
        'cp' => isset($body['codigoPostalEnvio']) ? trim((string) $body['codigoPostalEnvio']) : null,
        'provincia' => isset($body['provinciaEnvio']) ? trim((string) $body['provinciaEnvio']) : null,
        'pais' => isset($body['paisEnvio']) ? trim((string) $body['paisEnvio']) : null,
      ];
      // Comisiones: lo que no llegue en la petición se propone desde la ficha del cliente.
      $body = $this->comisionesPorDefectoCliente($body, $cliente);
      $comisiones = $this->normalizarComisiones($body, null);

      try {
        $this->pdo->prepare(
          'INSERT INTO PedidosClientes
            (Empresa, Pedido, Cliente, RazonSocial, NIF, Fecha, Puesto, Vendedor, Importe, Impreso,
             Actualizado, TrasModem, Estado, Situacion, SuPedido, Observaciones, Email, Transporte,
             DireccionEnvio, PoblacionEnvio, CodigoPostalEnvio, ProvinciaEnvio, PaisEnvio,
             ProveedorComision, ImporteComisionProveedor,
             TrabajadorComision1, PjeComision1, TrabajadorComision2, PjeComision2)
           VALUES
            (:empresa, :pedido, :cliente, :razon, :nif, GETDATE(), :puesto, :vendedor, :importe, 0,
             0, 0, :estado, :situacion, :suPedido, :observaciones, :email, :transporte,
             :direccion, :poblacion, :cp, :provincia, :pais,
             :proveedorComision, :importeComisionProveedor,
             :trabajadorComision1, :pjeComision1, :trabajadorComision2, :pjeComision2)'
        )->execute($params + $comisiones);
      } catch (\Throwable $e) {
        $this->pdo->prepare(
          'INSERT INTO PedidosClientes
            (Empresa, Pedido, Cliente, RazonSocial, Fecha, Puesto, Vendedor, Importe, Impreso, Actualizado, TrasModem, Estado, Situacion)
           VALUES
            (:empresa, :pedido, :cliente, :razon, GETDATE(), :puesto, :vendedor, :importe, 0, 0, 0, :estado, :situacion)'
        )->execute([
          'empresa' => $empresa,
          'pedido' => $pedido,
          'cliente' => $cliente,
          'razon' => $razon,
          'puesto' => $puesto,
          'vendedor' => $body['vendedor'] ?? null,
          'importe' => $importeTotal,
          'estado' => $body['estado'] ?? 'P',
          'situacion' => $body['situacion'] ?? 'A',
        ]);
      }

      // Aseguradora grabada en el propio pedido: la indicada o, si no, la del cliente y luego la de la tienda.
      $aseguradora = (new AseguradoraService($this->pdo))->paraAlta($body, $cliente, $empresa);
      $this->grabarAseguradora($empresa, $pedido, $aseguradora);
      $this->grabarMarcaEtiqueta($empresa, $pedido, $body['marcaEtiqueta'] ?? null);

      if (count($lineas) > 0) {
        $this->insertarLineas($empresa, $pedido, $lineas);
      }
      $this->pdo->commit();
    } catch (\Throwable $e) {
      $this->pdo->rollBack();
      throw $e;
    }

    $detalle = $this->obtener($empresa, $pedido);
    if ($detalle === null) {
      throw new \RuntimeException('Pedido creado pero no se pudo releer');
    }
    return $detalle;
  }

  /**
   * Reserva el siguiente pedido de cliente desde Empresas_Ges.UltPedidoCli (legacy FrmPedido).
   *
   * @return array{empresa: string, pedido: int, puesto: ?string, vendedor: ?string}
   */
  public function reservarPedido(string $empresa, ?string $puesto = null): array
  {
    $empresa = trim($empresa);
    if ($empresa === '') {
      throw new \InvalidArgumentException('Empresa (tienda) obligatoria');
    }

    $ownTx = !$this->pdo->inTransaction();
    if ($ownTx) {
      $this->pdo->beginTransaction();
    }
    try {
      $stmt = $this->pdo->prepare(
        'SELECT UltPedidoCli FROM Empresas_Ges WITH (UPDLOCK, ROWLOCK) WHERE Codigo = :e'
      );
      $stmt->execute(['e' => $empresa]);
      $row = $stmt->fetch(PDO::FETCH_ASSOC);
      if ($row === false) {
        throw new \RuntimeException('Tienda no encontrada', 404);
      }

      $pedido = (int) ($row['UltPedidoCli'] ?? 0) + 1;
      $this->pdo->prepare(
        'UPDATE Empresas_Ges SET UltPedidoCli = :n WHERE Codigo = :e'
      )->execute(['n' => $pedido, 'e' => $empresa]);

      $vendedor = null;
      $puestoLimpio = $puesto !== null ? trim($puesto) : '';
      if ($puestoLimpio !== '') {
        try {
          $ps = $this->pdo->prepare('SELECT RTRIM(Trabajador) FROM Puestos WHERE RTRIM(Puesto) = :p');
          $ps->execute(['p' => $puestoLimpio]);
          $trab = $ps->fetchColumn();
          if ($trab !== false && trim((string) $trab) !== '') {
            $vendedor = trim((string) $trab);
          }
        } catch (\Throwable $e) {
          $vendedor = null;
        }
      }

      if ($ownTx) {
        $this->pdo->commit();
      }
    } catch (\Throwable $e) {
      if ($ownTx && $this->pdo->inTransaction()) {
        $this->pdo->rollBack();
      }
      throw $e;
    }

    return [
      'empresa' => $empresa,
      'pedido' => $pedido,
      'puesto' => $puestoLimpio !== '' ? $puestoLimpio : null,
      'vendedor' => $vendedor,
    ];
  }

  /**
   * Actualiza cabecera y lineas de un pedido abierto (Actualizado=0).
   *
   * @param array{cliente?: string, puesto?: string, vendedor?: string, lineas?: list<array<string,mixed>>} $body
   */
  public function actualizar(string $empresa, int $pedido, array $body): array
  {
    $empresa = trim($empresa);
    $actual = $this->obtenerCabRaw($empresa, $pedido);
    if ($actual === null) {
      throw new \RuntimeException('Pedido no encontrado', 404);
    }
    if (!$this->esEditable($actual)) {
      throw new \RuntimeException('Pedido cerrado o no editable', 409);
    }

    $lineas = $body['lineas'] ?? null;
    if ($lineas !== null) {
      if (!is_array($lineas)) {
        throw new \InvalidArgumentException('Lineas invalidas');
      }
    }

    $cliente = array_key_exists('cliente', $body)
      ? trim((string) $body['cliente'])
      : trim((string) ($actual['Cliente'] ?? ''));
    if ($cliente === '') {
      throw new \InvalidArgumentException('Cliente obligatorio');
    }

    $this->pdo->beginTransaction();
    try {
      $importeTotal = null;
      if (is_array($lineas)) {
        $this->pdo->prepare(
          'DELETE FROM PedidosClientesLin WHERE Empresa = :e AND Pedido = :p'
        )->execute(['e' => $empresa, 'p' => $pedido]);
        $importeTotal = count($lineas) > 0
          ? $this->insertarLineas($empresa, $pedido, $lineas)
          : 0.0;
      } else {
        $importeTotal = $this->recalcularImporte($empresa, $pedido);
      }

      $razon = $this->razonSocialCliente($cliente);
      $puesto = array_key_exists('puesto', $body) ? ($body['puesto'] ?: null) : ($actual['Puesto'] ?? null);
      $vendedor = array_key_exists('vendedor', $body) ? ($body['vendedor'] ?: null) : ($actual['Vendedor'] ?? null);
      $suPedido = array_key_exists('suPedido', $body)
        ? $this->referenciaCliente($body['suPedido'])
        : (string) ($actual['SuPedido'] ?? '');
      $observaciones = array_key_exists('observaciones', $body)
        ? (string) $body['observaciones']
        : (string) ($actual['Observaciones'] ?? '');
      $email = array_key_exists('email', $body)
        ? trim((string) $body['email'])
        : trim((string) ($actual['Email'] ?? ''));
      $direccion = array_key_exists('direccionEnvio', $body)
        ? trim((string) $body['direccionEnvio'])
        : trim((string) ($actual['DireccionEnvio'] ?? ''));
      $poblacion = array_key_exists('poblacionEnvio', $body)
        ? trim((string) $body['poblacionEnvio'])
        : trim((string) ($actual['PoblacionEnvio'] ?? ''));
      $cp = array_key_exists('codigoPostalEnvio', $body)
        ? trim((string) $body['codigoPostalEnvio'])
        : trim((string) ($actual['CodigoPostalEnvio'] ?? ''));
      $provincia = array_key_exists('provinciaEnvio', $body)
        ? trim((string) $body['provinciaEnvio'])
        : trim((string) ($actual['ProvinciaEnvio'] ?? ''));
      $pais = array_key_exists('paisEnvio', $body)
        ? trim((string) $body['paisEnvio'])
        : trim((string) ($actual['PaisEnvio'] ?? ''));
      $transporte = array_key_exists('transporte', $body)
        ? trim((string) $body['transporte'])
        : trim((string) ($actual['Transporte'] ?? ''));
      $comisiones = $this->normalizarComisiones($body, $actual);

      try {
        $this->pdo->prepare(
          'UPDATE PedidosClientes SET
              Cliente = :cliente,
              RazonSocial = :razon,
              Puesto = :puesto,
              Vendedor = :vendedor,
              SuPedido = :suPedido,
              Observaciones = :observaciones,
              Email = :email,
              DireccionEnvio = :direccion,
              PoblacionEnvio = :poblacion,
              CodigoPostalEnvio = :cp,
              ProvinciaEnvio = :provincia,
              PaisEnvio = :pais,
              Transporte = :transporte,
              Importe = :importe,
              ProveedorComision = :proveedorComision,
              ImporteComisionProveedor = :importeComisionProveedor,
              TrabajadorComision1 = :trabajadorComision1,
              PjeComision1 = :pjeComision1,
              TrabajadorComision2 = :trabajadorComision2,
              PjeComision2 = :pjeComision2,
              Actualizado = 0
           WHERE Empresa = :e AND Pedido = :p'
        )->execute([
          'cliente' => $cliente,
          'razon' => $razon,
          'puesto' => $puesto,
          'vendedor' => $vendedor,
          'suPedido' => $suPedido,
          'observaciones' => $observaciones,
          'email' => $email,
          'direccion' => $direccion,
          'poblacion' => $poblacion,
          'cp' => $cp,
          'provincia' => $provincia,
          'pais' => $pais,
          'transporte' => $transporte,
          'importe' => $importeTotal,
          'e' => $empresa,
          'p' => $pedido,
        ] + $comisiones);
      } catch (\Throwable $e) {
        $this->pdo->prepare(
          'UPDATE PedidosClientes SET
              Cliente = :cliente,
              RazonSocial = :razon,
              Puesto = :puesto,
              Vendedor = :vendedor,
              Importe = :importe,
              Actualizado = 0
           WHERE Empresa = :e AND Pedido = :p'
        )->execute([
          'cliente' => $cliente,
          'razon' => $razon,
          'puesto' => $puesto,
          'vendedor' => $vendedor,
          'importe' => $importeTotal,
          'e' => $empresa,
          'p' => $pedido,
        ]);
      }

      if (array_key_exists('marcaEtiqueta', $body)) {
        $this->grabarMarcaEtiqueta($empresa, $pedido, $body['marcaEtiqueta']);
      }

      // Cambiar de cliente no recalcula la aseguradora: solo cambia si se envía expresamente.
      if (array_key_exists('aseguradoraCodigo', $body)) {
        $actualAseg = trim((string) ($actual['AseguradoraCodigo'] ?? ''));
        $nuevaAseg = (new AseguradoraService($this->pdo))->validarAsignable(
          $body['aseguradoraCodigo'] === null ? null : (string) $body['aseguradoraCodigo'],
          $actualAseg
        );
        $this->grabarAseguradora($empresa, $pedido, $nuevaAseg);
      }

      $this->pdo->commit();
    } catch (\Throwable $e) {
      $this->pdo->rollBack();
      throw $e;
    }

    $detalle = $this->obtener($empresa, $pedido);
    if ($detalle === null) {
      throw new \RuntimeException('Pedido actualizado pero no se pudo releer');
    }
    return $detalle;
  }

  /**
   * Convierte cantidades a servir en albaran de venta (Tipo A) y actualiza servido del pedido.
   *
   * La empresa emisora del albarán (empresaEmisora) puede ser otra que la creadora del pedido; el
   * albarán se numera y se emite con los datos de la emisora y guarda la empresa del pedido.
   *
   * @param array{puesto?: string, vendedor?: string, servirPendiente?: bool, empresaEmisora?: string} $body
   * @return array{pedido: array<string,mixed>, venta: array<string,mixed>}
   */
  public function convertirAVenta(string $empresa, int $pedido, array $body = []): array
  {
    if ($this->ventas === null) {
      throw new \RuntimeException('Servicio de ventas no disponible para conversion');
    }

    $empresa = trim($empresa);
    $detalle = $this->obtener($empresa, $pedido);
    if ($detalle === null) {
      throw new \RuntimeException('Pedido no encontrado', 404);
    }
    if (empty($detalle['editable'])) {
      throw new \RuntimeException('Pedido cerrado o no editable', 409);
    }

    $servirPendiente = !empty($body['servirPendiente']);
    $emisora = trim((string) ($body['empresaEmisora'] ?? ''));
    $emisora = $emisora === ''
      ? $empresa
      : (new EmpresaDocumentoService($this->pdo))->validarEmisora($emisora, $empresa, (string) ($body['puesto'] ?? $detalle['puesto'] ?? ''));
    /** @var list<array<string,mixed>> $lineasPedido */
    $lineasPedido = $detalle['lineas'] ?? [];
    $lineasVenta = [];
    $servidas = [];

    foreach ($lineasPedido as $lin) {
      $articulo = trim((string) ($lin['articulo'] ?? ''));
      if ($articulo === '') {
        continue;
      }
      if (strtoupper($articulo) === 'NO') {
        $texto = trim((string) ($lin['descripcion'] ?? ''));
        if ($texto === '') {
          continue;
        }
        $lineasVenta[] = [
          'articulo' => 'NO',
          'descripcion' => $texto,
          'cantidad' => 0,
          'precio' => 0,
          'pjeDto' => 0,
          'importe' => 0,
          'anotacion' => '',
          'transportista' => '',
          'nroLin' => 0,
        ];
        continue;
      }
      $pedida = (float) ($lin['cantidadPedida'] ?? 0);
      $servida = (float) ($lin['cantidadServida'] ?? 0);
      $pendiente = max(0.0, $pedida - $servida);
      $aServir = $servirPendiente
        ? $pendiente
        : (float) ($lin['cantidadAServir'] ?? 0);
      if ($aServir <= 0.00001) {
        continue;
      }
      if ($aServir > $pendiente + 0.0001) {
        throw new \InvalidArgumentException(
          "Cantidad a servir ({$aServir}) supera el pendiente ({$pendiente}) del articulo {$articulo}"
        );
      }
      $precio = (float) ($lin['precio'] ?? 0);
      $pjeDto = (float) ($lin['pjeDto'] ?? 0);
      $anotacion = trim((string) ($lin['anotacion'] ?? ''));
      $transportista = trim((string) ($lin['transportista'] ?? ''));
      if ($transportista === '') {
        $transportista = trim((string) ($detalle['transporte'] ?? ''));
      }
      $lineasVenta[] = [
        'articulo' => $articulo,
        'descripcion' => $lin['descripcion'] ?? null,
        'cantidad' => $aServir,
        'precio' => $precio,
        'pjeDto' => $pjeDto,
        'importe' => round($aServir * $precio * (1 - $pjeDto / 100), 2),
        'anotacion' => $anotacion,
        'transportista' => $transportista,
        'nroLin' => (int) ($lin['nroLin'] ?? 0),
        // La zona de la línea del pedido pasa a la línea del albarán.
        'zona' => $lin['zona'] ?? null,
      ];
      $servidas[] = [
        'nroLin' => (int) ($lin['nroLin'] ?? 0),
        'cantidadAServir' => $aServir,
      ];
    }

    $hayArticuloAServir = false;
    foreach ($lineasVenta as $lin) {
      if (strtoupper(trim((string) ($lin['articulo'] ?? ''))) !== 'NO') {
        $hayArticuloAServir = true;
        break;
      }
    }
    if (!$hayArticuloAServir) {
      throw new \InvalidArgumentException(
        'No hay cantidades a servir. Indique cantidad a servir en las lineas o use servirPendiente.'
      );
    }
    $this->acomodarComentariosAlTransportista($lineasVenta);

    $puesto = trim((string) ($body['puesto'] ?? $detalle['puesto'] ?? ''));
    if ($puesto === '') {
      $puesto = '99';
    }
    $vendedor = trim((string) ($body['vendedor'] ?? $detalle['vendedor'] ?? ''));
    if ($vendedor === '' && $puesto !== '' && $puesto !== '99') {
      $vendedor = $this->trabajadorDePuesto($puesto) ?? '';
    }
    $vendedor = $vendedor !== '' ? $vendedor : null;

    $clienteCod = trim((string) ($detalle['cliente'] ?? ''));
    $fiscal = $this->direccionFiscalCliente($clienteCod);

    $grupos = [];
    foreach ($lineasVenta as $lin) {
      $clave = trim((string) ($lin['transportista'] ?? ''));
      $grupos[$clave][] = $lin;
    }
    $ventas = [];
    foreach ($grupos as $transportista => $grupo) {
      $lineasGrupo = [];
      $servidasGrupo = [];
      foreach ($grupo as $lin) {
        $esComentario = strtoupper(trim((string) ($lin['articulo'] ?? ''))) === 'NO';
        $nota = trim((string) ($lin['anotacion'] ?? ''));
        unset($lin['anotacion'], $lin['transportista']);
        $nro = (int) ($lin['nroLin'] ?? 0);
        unset($lin['nroLin']);
        $lineasGrupo[] = $lin;
        if ($esComentario) {
          continue;
        }
        if ($nota !== '') {
          $lineasGrupo[] = [
            'articulo' => 'NO',
            'descripcion' => $nota,
            'cantidad' => 0,
            'precio' => 0,
            'pjeDto' => 0,
            'importe' => 0,
          ];
        }
        if ($nro > 0) {
          $servidasGrupo[] = ['nroLin' => $nro, 'cantidadAServir' => (float) $lin['cantidad']];
        }
      }
      $ventas[] = $this->ventas->crear([
        'empresa' => $emisora,
        'empresaPedido' => $empresa,
        'cliente' => $detalle['cliente'],
        'razonSocial' => $detalle['razonSocial'] ?? $fiscal['razonSocial'],
        'nif' => $detalle['nif'] ?? $fiscal['nif'],
        'puesto' => $puesto,
        'vendedor' => $vendedor,
        'vendedorApertura' => $vendedor,
        'pedido' => $pedido,
        'facturaTipo' => 'R',
        'direccionEnvio' => $fiscal['direccion'],
        'poblacionEnvio' => $fiscal['poblacion'],
        'codigoPostalEnvio' => $fiscal['codigoPostal'],
        'provinciaEnvio' => $fiscal['provincia'],
        'paisEnvio' => $fiscal['pais'],
        'telefono' => $fiscal['telefono'],
        'telefono2' => $fiscal['telefono2'],
        'email' => $detalle['email'] ?? $fiscal['email'],
        'transporte' => $transportista !== '' ? $transportista : ($detalle['transporte'] ?? null),
        'suPedido' => $detalle['suPedido'] ?? null,
        'referencia1' => $detalle['suPedido'] ?? null,
        // El albarán conserva la aseguradora del pedido (ninguna incluida): no se recalcula.
        'aseguradoraCodigo' => $detalle['aseguradoraCodigo'] ?? null,
        'aseguradoraHeredada' => true,
        'lineas' => $lineasGrupo,
      ]);
      $this->aplicarServido($empresa, $pedido, $servidasGrupo);
    }
    // Si el pedido ha quedado totalmente servido, el último albarán cuadra el importe fijo del proveedor
    // (la suma de los albaranes es exactamente lo pactado en el pedido).
    $ultima = end($ventas);
    if (is_array($ultima) && $this->estaCompletamenteServido($empresa, $pedido)) {
      (new ComisionesDocumentoService($this->pdo))->cuadrarProveedorPedido(
        $empresa,
        $pedido,
        trim((string) ($ultima['empresa'] ?? $emisora)),
        (string) ($ultima['tipo'] ?? 'A'),
        (int) ($ultima['albaran'] ?? 0)
      );
    }
    $this->traspasarPagosAlGenerar($empresa, $pedido, $ventas);
    $venta = $ventas[0];

    $pedidoAct = $this->obtener($empresa, $pedido);
    if ($pedidoAct === null) {
      throw new \RuntimeException('Venta creada pero no se pudo releer el pedido');
    }

    return [
      'pedido' => $pedidoAct,
      'venta' => $venta,
      'ventas' => $ventas,
    ];
  }

  /**
   * @param list<array<string, mixed>> $ventas
   */
  private function traspasarPagosAlGenerar(string $empresa, int $pedido, array &$ventas): void
  {
    if ($this->pagos === null || $ventas === []) {
      return;
    }
    $destinos = [];
    foreach ($ventas as $venta) {
      $destinos[] = [
        'tipo' => trim((string) ($venta['tipo'] ?? '')),
        'albaran' => (int) ($venta['albaran'] ?? 0),
        'importe' => round((float) ($venta['importe'] ?? 0), 2),
        'empresa' => trim((string) ($venta['empresa'] ?? '')),
      ];
    }
    $totales = $this->pagos->traspasarAAlbaranes($empresa, $pedido, $destinos);
    foreach ($ventas as &$venta) {
      $clave = trim((string) ($venta['tipo'] ?? '')) . '|' . (int) ($venta['albaran'] ?? 0);
      if (array_key_exists($clave, $totales)) {
        $venta['pagoACuenta'] = $totales[$clave];
      }
    }
    unset($venta);
  }

  private function totalPagosACuenta(string $empresa, int $pedido): float
  {
    try {
      $st = $this->pdo->prepare(
        'SELECT ISNULL(SUM(Importe), 0) FROM PagosACuentaPedido WHERE Empresa = :e AND Pedido = :p'
      );
      $st->execute(['e' => $empresa, 'p' => $pedido]);
      $total = round((float) $st->fetchColumn(), 2);
      $st->closeCursor();
      return $total;
    } catch (\Throwable $e) {
      return 0.0;
    }
  }

  public function marcarImpreso(string $empresa, int $pedido): array
  {
    $upd = $this->pdo->prepare(
      'UPDATE PedidosClientes SET Impreso = 1 WHERE Empresa = :empresa AND Pedido = :pedido'
    );
    $upd->execute(['empresa' => $empresa, 'pedido' => $pedido]);
    if ($upd->rowCount() === 0) {
      $existe = $this->obtener($empresa, $pedido);
      if ($existe === null) {
        throw new \RuntimeException('Pedido no encontrado', 404);
      }
    }
    $detalle = $this->obtener($empresa, $pedido);
    if ($detalle === null) {
      throw new \RuntimeException('Pedido no encontrado', 404);
    }
    return $detalle;
  }

  /**
   * @param list<array{nroLin: int, cantidadAServir: float}> $servidas
   */
  private function aplicarServido(string $empresa, int $pedido, array $servidas): void
  {
    $this->pdo->beginTransaction();
    try {
      $updLin = $this->pdo->prepare(
        'UPDATE PedidosClientesLin SET
            CantidadServida = ISNULL(CantidadServida, 0) + :qty,
            CantidadaServir = 0
         WHERE Empresa = :e AND Pedido = :p AND NroLin = :n'
      );
      foreach ($servidas as $s) {
        $updLin->execute([
          'qty' => $s['cantidadAServir'],
          'e' => $empresa,
          'p' => $pedido,
          'n' => $s['nroLin'],
        ]);
      }

      $completo = $this->estaCompletamenteServido($empresa, $pedido);
      $importe = $this->recalcularImporte($empresa, $pedido);
      $this->pdo->prepare(
        'UPDATE PedidosClientes SET
            Importe = :imp,
            Situacion = \' \',
            Actualizado = :act
         WHERE Empresa = :e AND Pedido = :p'
      )->execute([
        'imp' => $importe,
        'act' => $completo ? 1 : 0,
        'e' => $empresa,
        'p' => $pedido,
      ]);

      $this->pdo->commit();
    } catch (\Throwable $e) {
      $this->pdo->rollBack();
      throw $e;
    }
  }

  private function estaCompletamenteServido(string $empresa, int $pedido): bool
  {
    $st = $this->pdo->prepare(
      'SELECT COUNT(*) FROM PedidosClientesLin
       WHERE Empresa = :e AND Pedido = :p
         AND ISNULL(CantidadServida, 0) + 0.0001 < ISNULL(CantidadPedida, 0)'
    );
    $st->execute(['e' => $empresa, 'p' => $pedido]);
    return (int) $st->fetchColumn() === 0;
  }

  /**
   * @param list<array<string, mixed>> $lineas
   */
  private function insertarLineas(string $empresa, int $pedido, array $lineas): float
  {
    $importeTotal = 0.0;
    $n = 0;
    // En MySQL NroLin no se genera solo: se numeran las líneas 1, 2, 3… del pedido.
    $nroLinAuto = $this->motorDbEsMysql();
    $colNro = $nroLinAuto ? 'NroLin, ' : '';
    $valNro = $nroLinAuto ? ':nroLin, ' : '';
    foreach ($lineas as $lin) {
      $articulo = trim((string) ($lin['articulo'] ?? ''));
      if ($articulo === '') {
        throw new \InvalidArgumentException('Cada linea requiere articulo');
      }
      $esComentario = strtoupper($articulo) === 'NO';
      if ($esComentario) {
        $articulo = 'NO';
      }
      $n++;
      $nroLinParam = $nroLinAuto ? ['nroLin' => $n] : [];
      $cant = $esComentario ? 0.0 : (float) ($lin['cantidadPedida'] ?? 0);
      $servida = $esComentario ? 0.0 : (float) ($lin['cantidadServida'] ?? 0);
      $aServir = $esComentario ? 0.0 : (float) ($lin['cantidadAServir'] ?? 0);
      $precio = $esComentario ? 0.0 : (float) ($lin['precio'] ?? 0);
      $pjeDto = $esComentario ? 0.0 : (float) ($lin['pjeDto'] ?? 0);
      $pjeIva = $esComentario ? 0.0 : (float) ($lin['pjeIva'] ?? 0);
      $importe = $esComentario ? 0.0 : round($cant * $precio * (1 - $pjeDto / 100), 2);
      $importeTotal += $importe;
      $desc = $esComentario
        ? trim((string) ($lin['descripcion'] ?? ''))
        : ($lin['descripcion'] ?? $this->descripcionArticulo($articulo));
      $zona = $lin['zona'] ?? null;
      $lote = $lin['loteVenta'] ?? null;
      $ok = false;
      try {
        $this->pdo->prepare(
          'INSERT INTO PedidosClientesLin
            (' . $colNro . 'Empresa, Pedido, Articulo, Descripcion, CantidadPedida, CantidadServida, CantidadaServir,
             Precio, PjeDto, Importe, PjeIva, Zona, LoteVenta, Anotacion, Transportista)
           VALUES
            (' . $valNro . ':empresa, :pedido, :articulo, :descripcion, :cant, :servida, :aservir,
             :precio, :pjeDto, :importe, :pjeIva, :zona, :lote, :anotacion, :transportista)'
        )->execute($nroLinParam + [
          'empresa' => $empresa,
          'pedido' => $pedido,
          'articulo' => $articulo,
          'descripcion' => $desc,
          'cant' => $cant,
          'servida' => $servida,
          'aservir' => $aServir,
          'precio' => $precio,
          'pjeDto' => $pjeDto,
          'importe' => $importe,
          'pjeIva' => $pjeIva,
          'zona' => $zona,
          'lote' => $lote,
          'anotacion' => mb_substr(trim((string) ($lin['anotacion'] ?? '')), 0, 80),
          'transportista' => mb_substr(trim((string) ($lin['transportista'] ?? '')), 0, 25),
        ]);
        $ok = true;
      } catch (\Throwable $e) {
        // fallback esquemas más simples
      }
      if (!$ok) {
        try {
          $this->pdo->prepare(
            'INSERT INTO PedidosClientesLin
              (' . $colNro . 'Empresa, Pedido, Articulo, Descripcion, CantidadPedida, CantidadServida, CantidadaServir, Precio, Importe)
             VALUES
              (' . $valNro . ':empresa, :pedido, :articulo, :descripcion, :cant, :servida, :aservir, :precio, :importe)'
          )->execute($nroLinParam + [
            'empresa' => $empresa,
            'pedido' => $pedido,
            'articulo' => $articulo,
            'descripcion' => $desc,
            'cant' => $cant,
            'servida' => $servida,
            'aservir' => $aServir,
            'precio' => $precio,
            'importe' => $importe,
          ]);
        } catch (\Throwable $e) {
          $this->pdo->prepare(
            'INSERT INTO PedidosClientesLin
              (' . $colNro . 'Empresa, Pedido, Articulo, CantidadPedida, CantidadServida, CantidadaServir, Precio, Importe)
             VALUES
              (' . $valNro . ':empresa, :pedido, :articulo, :cant, :servida, :aservir, :precio, :importe)'
          )->execute($nroLinParam + [
            'empresa' => $empresa,
            'pedido' => $pedido,
            'articulo' => $articulo,
            'cant' => $cant,
            'servida' => $servida,
            'aservir' => $aServir,
            'precio' => $precio,
            'importe' => $importe,
          ]);
        }
      }
    }
    if ($n < 1) {
      throw new \InvalidArgumentException('El pedido debe tener al menos una linea');
    }
    return round($importeTotal, 2);
  }

  private function motorDbEsMysql(): bool
  {
    $cfg = Database::resolveConfig();
    return strtolower((string) ($cfg['motor'] ?? 'sqlsrv')) === 'mysql';
  }

  private function recalcularImporte(string $empresa, int $pedido): float
  {
    $st = $this->pdo->prepare(
      'SELECT ISNULL(SUM(Importe), 0) FROM PedidosClientesLin WHERE Empresa = :e AND Pedido = :p'
    );
    $st->execute(['e' => $empresa, 'p' => $pedido]);
    return round((float) $st->fetchColumn(), 2);
  }

  /** @return array<string, mixed>|null */
  private function grabarAseguradora(string $empresa, int $pedido, ?string $aseguradora): void
  {
    try {
      $this->pdo->prepare(
        'UPDATE PedidosClientes SET AseguradoraCodigo = :a WHERE Empresa = :e AND Pedido = :p'
      )->execute(['a' => $aseguradora, 'e' => $empresa, 'p' => $pedido]);
    } catch (\PDOException $e) {
      // Esquema antiguo sin la columna: el pedido se guarda sin aseguradora.
    }
  }

  /** Marca de etiqueta del pedido: texto libre (máx. 40), vacío = sin marca. */
  /** Referencia del cliente (columna SuPedido, 20 caracteres): se rechaza si no cabe en vez de truncarla. */
  private function referenciaCliente(mixed $valor): string
  {
    $texto = trim((string) ($valor ?? ''));
    if (mb_strlen($texto) > 20) {
      throw new \InvalidArgumentException('La referencia del cliente admite como máximo 20 caracteres');
    }

    return $texto;
  }

  private function grabarMarcaEtiqueta(string $empresa, int $pedido, mixed $marca): void
  {
    $texto = mb_substr(trim((string) ($marca ?? '')), 0, 40);
    try {
      $this->pdo->prepare(
        'UPDATE PedidosClientes SET MarcaEtiqueta = :m WHERE Empresa = :e AND Pedido = :p'
      )->execute(['m' => $texto !== '' ? $texto : null, 'e' => $empresa, 'p' => $pedido]);
    } catch (\PDOException $e) {
      // Esquema antiguo sin la columna: el pedido se guarda sin marca de etiqueta.
    }
  }

  /**
   * Completa el cuerpo con los comisionistas de la ficha del cliente cuando la petición no los trae.
   * Solo se usa al crear el pedido: después el pedido conserva lo suyo aunque cambie el cliente.
   *
   * @param array<string, mixed> $body
   * @return array<string, mixed>
   */
  private function comisionesPorDefectoCliente(array $body, string $cliente): array
  {
    $claves = ['trabajadorComision1' => 'TrabajadorComision1', 'pjeComision1' => 'PjeComision1',
      'trabajadorComision2' => 'TrabajadorComision2', 'pjeComision2' => 'PjeComision2'];
    $faltan = array_filter(array_keys($claves), static fn (string $k): bool => !array_key_exists($k, $body));
    if ($faltan === [] || $cliente === '') {
      return $body;
    }
    try {
      $st = $this->pdo->prepare(
        'SELECT TrabajadorComision1, PjeComision1, TrabajadorComision2, PjeComision2
         FROM Clientes WHERE RTRIM(Codigo) = :c'
      );
      $st->execute(['c' => $cliente]);
      $fila = $st->fetch(PDO::FETCH_ASSOC);
    } catch (\Throwable $e) {
      return $body;
    }
    if (!is_array($fila)) {
      return $body;
    }
    foreach ($faltan as $k) {
      $valor = $fila[$claves[$k]] ?? null;
      $body[$k] = $valor === null ? '' : (is_string($valor) ? trim($valor) : $valor);
    }
    // Un trabajador de baja o inexistente en la ficha no debe impedir crear el pedido: se omite.
    foreach (['1', '2'] as $n) {
      $cod = trim((string) ($body['trabajadorComision' . $n] ?? ''));
      if ($cod !== '' && !$this->existeTrabajadorActivo($cod)) {
        $body['trabajadorComision' . $n] = '';
        $body['pjeComision' . $n] = 0;
      }
    }
    if (strcasecmp((string) $body['trabajadorComision1'], (string) $body['trabajadorComision2']) === 0
      && trim((string) $body['trabajadorComision1']) !== '') {
      $body['trabajadorComision2'] = '';
      $body['pjeComision2'] = 0;
    }

    return $body;
  }

  private function obtenerCabRaw(string $empresa, int $pedido): ?array
  {
    $stmt = $this->pdo->prepare(
      'SELECT * FROM PedidosClientes WHERE Empresa = :empresa AND Pedido = :pedido'
    );
    $stmt->execute(['empresa' => $empresa, 'pedido' => $pedido]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row === false ? null : $row;
  }

  /** @param array<string, mixed> $cab */
  private function esEditable(array $cab): bool
  {
    if (!empty($cab['Actualizado']) || !empty($cab['actualizado'])) {
      return false;
    }
    if (!empty($cab['TrasModem']) || !empty($cab['trasModem'])) {
      return false;
    }
    return true;
  }

  /**
   * Un comentario sigue al artículo anterior (o al siguiente, si va el primero)
   * para no abrir un albarán aparte por no tener transportista.
   *
   * @param list<array<string, mixed>> $lineas
   */
  private function acomodarComentariosAlTransportista(array &$lineas): void
  {
    $n = count($lineas);
    for ($i = 0; $i < $n; $i++) {
      if (strtoupper(trim((string) ($lineas[$i]['articulo'] ?? ''))) !== 'NO') {
        continue;
      }
      $clave = '';
      for ($j = $i - 1; $j >= 0; $j--) {
        if (strtoupper(trim((string) ($lineas[$j]['articulo'] ?? ''))) === 'NO') {
          continue;
        }
        $clave = trim((string) ($lineas[$j]['transportista'] ?? ''));
        break;
      }
      if ($clave === '') {
        for ($j = $i + 1; $j < $n; $j++) {
          if (strtoupper(trim((string) ($lineas[$j]['articulo'] ?? ''))) === 'NO') {
            continue;
          }
          $clave = trim((string) ($lineas[$j]['transportista'] ?? ''));
          break;
        }
      }
      $lineas[$i]['transportista'] = $clave;
    }
  }

  /** @param list<array<string, mixed>> $lineas */
  private function hayCantidadAServir(array $lineas): bool
  {
    foreach ($lineas as $lin) {
      $a = (float) ($lin['cantidadAServir'] ?? 0);
      $pend = (float) ($lin['pendiente'] ?? 0);
      if ($a > 0.00001 || $pend > 0.00001) {
        return true;
      }
    }
    return false;
  }

  private function nextPedido(string $empresa): int
  {
    try {
      $reserva = $this->reservarPedido($empresa, null);
      return (int) $reserva['pedido'];
    } catch (\Throwable $e) {
      $stmt = $this->pdo->prepare(
        'SELECT ISNULL(MAX(Pedido), 0) + 1 FROM PedidosClientes WHERE Empresa = :empresa'
      );
      $stmt->execute(['empresa' => $empresa]);
      return (int) $stmt->fetchColumn();
    }
  }

  private function campoCliente(string $cliente, string $campo): ?string
  {
    $cols = [
      'NIF' => 'NIF',
      'RazonSocial' => 'RazonSocial',
      'Direccion' => 'Direccion',
      'Poblacion' => 'Poblacion',
      'CodigoPostal' => 'CodigoPostal',
      'Provincia' => 'Provincia',
      'Pais' => 'Pais',
      'Telefono1' => 'Telefono1',
      'Telefono2' => 'Telefono2',
      'Email' => 'Email',
    ];
    if (!isset($cols[$campo])) {
      return null;
    }
    $col = $cols[$campo];
    try {
      $st = $this->pdo->prepare("SELECT {$col} FROM Clientes WHERE Codigo = :c");
      $st->execute(['c' => $cliente]);
      $v = $st->fetchColumn();
      return $v !== false && trim((string) $v) !== '' ? trim((string) $v) : null;
    } catch (\Throwable $e) {
      return null;
    }
  }

  /**
   * Direccion fiscal del cliente (legacy: se copia a DireccionEnvio* de AlbaranesVentasCab).
   *
   * @return array{
   *   razonSocial: ?string,
   *   nif: ?string,
   *   direccion: ?string,
   *   poblacion: ?string,
   *   codigoPostal: ?string,
   *   provincia: ?string,
   *   pais: ?string,
   *   telefono: ?string,
   *   telefono2: ?string,
   *   email: ?string
   * }
   */
  private function direccionFiscalCliente(string $cliente): array
  {
    $cliente = trim($cliente);
    if ($cliente === '') {
      return [
        'razonSocial' => null,
        'nif' => null,
        'direccion' => null,
        'poblacion' => null,
        'codigoPostal' => null,
        'provincia' => null,
        'pais' => null,
        'telefono' => null,
        'telefono2' => null,
        'email' => null,
      ];
    }
    try {
      $st = $this->pdo->prepare(
        'SELECT RazonSocial, NIF, Direccion, Poblacion, CodigoPostal, Provincia, Pais,
                Telefono1, Telefono2, Email
         FROM Clientes WHERE Codigo = :c'
      );
      $st->execute(['c' => $cliente]);
      $row = $st->fetch(PDO::FETCH_ASSOC);
      if ($row === false) {
        return $this->direccionFiscalCliente('');
      }
      $trim = static function ($v): ?string {
        if ($v === null) {
          return null;
        }
        $s = trim((string) $v);
        return $s !== '' ? $s : null;
      };
      return [
        'razonSocial' => $trim($row['RazonSocial'] ?? null),
        'nif' => $trim($row['NIF'] ?? null),
        'direccion' => $trim($row['Direccion'] ?? null),
        'poblacion' => $trim($row['Poblacion'] ?? null),
        'codigoPostal' => $trim($row['CodigoPostal'] ?? null),
        'provincia' => $trim($row['Provincia'] ?? null),
        'pais' => $trim($row['Pais'] ?? null),
        'telefono' => $trim($row['Telefono1'] ?? null),
        'telefono2' => $trim($row['Telefono2'] ?? null),
        'email' => $trim($row['Email'] ?? null),
      ];
    } catch (\Throwable $e) {
      return $this->direccionFiscalCliente('');
    }
  }

  private function trabajadorDePuesto(string $puesto): ?string
  {
    $puesto = trim($puesto);
    if ($puesto === '') {
      return null;
    }
    try {
      $ps = $this->pdo->prepare('SELECT RTRIM(Trabajador) FROM Puestos WHERE RTRIM(Puesto) = :p');
      $ps->execute(['p' => $puesto]);
      $trab = $ps->fetchColumn();
      if ($trab === false) {
        return null;
      }
      $s = trim((string) $trab);
      return $s !== '' ? $s : null;
    } catch (\Throwable $e) {
      return null;
    }
  }

  private function razonSocialCliente(string $cliente): ?string
  {
    return $this->campoCliente($cliente, 'RazonSocial');
  }

  private function descripcionArticulo(string $articulo): ?string
  {
    try {
      $st = $this->pdo->prepare('SELECT Descripcion FROM Articulos WHERE Codigo = :c');
      $st->execute(['c' => $articulo]);
      $v = $st->fetchColumn();
      return $v !== false ? (string) $v : null;
    } catch (\Throwable $e) {
      return null;
    }
  }

  /**
   * Comisión de proveedor (importe fijo) y dos de trabajador (porcentaje).
   * Vacío en los dos campos de un par = sin esa comisión.
   *
   * @param array<string, mixed> $body
   * @param array<string, mixed>|null $actual
   * @return array{
   *   proveedorComision: ?string,
   *   importeComisionProveedor: ?float,
   *   trabajadorComision1: ?string,
   *   pjeComision1: ?float,
   *   trabajadorComision2: ?string,
   *   pjeComision2: ?float
   * }
   */
  private function normalizarComisiones(array $body, ?array $actual): array
  {
    $proveedor = $this->textoComision($body, 'proveedorComision', $actual, 'ProveedorComision');
    $importeProv = $this->numeroComision($body, 'importeComisionProveedor', $actual, 'ImporteComisionProveedor');
    if ($proveedor === '' && $importeProv <= 0) {
      $proveedorOut = null;
      $importeOut = null;
    } elseif ($proveedor === '' || $importeProv <= 0) {
      throw new \InvalidArgumentException(
        'La comisión de proveedor necesita el código del proveedor y un importe mayor que cero'
      );
    } elseif (!$this->existeProveedor($proveedor)) {
      throw new \InvalidArgumentException("El proveedor {$proveedor} no existe");
    } else {
      $proveedorOut = mb_substr($proveedor, 0, 15);
      $importeOut = round($importeProv, 2);
    }

    $t1 = $this->textoComision($body, 'trabajadorComision1', $actual, 'TrabajadorComision1');
    $p1 = $this->numeroComision($body, 'pjeComision1', $actual, 'PjeComision1');
    $t2 = $this->textoComision($body, 'trabajadorComision2', $actual, 'TrabajadorComision2');
    $p2 = $this->numeroComision($body, 'pjeComision2', $actual, 'PjeComision2');
    [$t1Out, $p1Out] = $this->normalizarComisionTrabajador($t1, $p1, '1');
    [$t2Out, $p2Out] = $this->normalizarComisionTrabajador($t2, $p2, '2');
    if ($t1Out !== null && $t2Out !== null && strcasecmp($t1Out, $t2Out) === 0) {
      throw new \InvalidArgumentException('El mismo trabajador no puede llevar las dos comisiones');
    }

    return [
      'proveedorComision' => $proveedorOut,
      'importeComisionProveedor' => $importeOut,
      'trabajadorComision1' => $t1Out,
      'pjeComision1' => $p1Out,
      'trabajadorComision2' => $t2Out,
      'pjeComision2' => $p2Out,
    ];
  }

  /**
   * @return array{0: ?string, 1: ?float}
   */
  private function normalizarComisionTrabajador(string $codigo, float $pje, string $cual): array
  {
    if ($codigo === '' && $pje <= 0) {
      return [null, null];
    }
    if ($codigo === '' || $pje <= 0) {
      throw new \InvalidArgumentException(
        "La comisión del trabajador {$cual} necesita el código y un porcentaje mayor que cero"
      );
    }
    if ($pje > 100) {
      throw new \InvalidArgumentException(
        "El porcentaje de la comisión del trabajador {$cual} no puede pasar de 100"
      );
    }
    if (!$this->existeTrabajadorActivo($codigo)) {
      throw new \InvalidArgumentException("El trabajador {$codigo} no existe o está de baja");
    }

    return [mb_substr($codigo, 0, 4), round($pje, 4)];
  }

  /** @param array<string, mixed> $body @param array<string, mixed>|null $actual */
  private function textoComision(array $body, string $key, ?array $actual, string $columna): string
  {
    if (array_key_exists($key, $body)) {
      return trim((string) $body[$key]);
    }
    if ($actual === null) {
      return '';
    }

    return trim((string) ($this->cabCampo($actual, $columna) ?? ''));
  }

  /** @param array<string, mixed> $body @param array<string, mixed>|null $actual */
  private function numeroComision(array $body, string $key, ?array $actual, string $columna): float
  {
    if (array_key_exists($key, $body)) {
      return (float) $body[$key];
    }
    if ($actual === null) {
      return 0.0;
    }

    return (float) ($this->cabCampo($actual, $columna) ?? 0);
  }

  /** @param array<string, mixed> $cab */
  private function cabCampo(array $cab, string $nombre): mixed
  {
    if (array_key_exists($nombre, $cab)) {
      return $cab[$nombre];
    }
    $buscado = strtolower($nombre);
    foreach ($cab as $clave => $valor) {
      if (strtolower((string) $clave) === $buscado) {
        return $valor;
      }
    }

    return null;
  }

  private function existeProveedor(string $codigo): bool
  {
    $st = $this->pdo->prepare('SELECT 1 FROM Proveedores WHERE RTRIM(Codigo) = :c');
    $st->execute(['c' => $codigo]);

    return $st->fetchColumn() !== false;
  }

  private function existeTrabajadorActivo(string $codigo): bool
  {
    $st = $this->pdo->prepare(
      'SELECT 1 FROM Vendedores WHERE RTRIM(Codigo) = :c AND ISNULL(Baja, 0) = 0'
    );
    $st->execute(['c' => $codigo]);

    return $st->fetchColumn() !== false;
  }

  /** @param array<string, mixed> $detalle @param array<string, mixed> $cab */
  private function anexarComisiones(array &$detalle, array $cab): void
  {
    $proveedor = trim((string) ($this->cabCampo($cab, 'ProveedorComision') ?? ''));
    $importeProv = $this->cabCampo($cab, 'ImporteComisionProveedor');
    $t1 = trim((string) ($this->cabCampo($cab, 'TrabajadorComision1') ?? ''));
    $p1 = $this->cabCampo($cab, 'PjeComision1');
    $t2 = trim((string) ($this->cabCampo($cab, 'TrabajadorComision2') ?? ''));
    $p2 = $this->cabCampo($cab, 'PjeComision2');
    $detalle['proveedorComision'] = $proveedor;
    $detalle['importeComisionProveedor'] = $importeProv === null || $importeProv === '' ? 0.0 : (float) $importeProv;
    $detalle['trabajadorComision1'] = $t1;
    $detalle['pjeComision1'] = $p1 === null || $p1 === '' ? 0.0 : (float) $p1;
    $detalle['trabajadorComision2'] = $t2;
    $detalle['pjeComision2'] = $p2 === null || $p2 === '' ? 0.0 : (float) $p2;
  }

  /** @param array<string, mixed> $row */
  private function mapResumen(array $row): array
  {
    $actualizado = !empty($row['Actualizado']);
    return [
      'empresa' => (string) $row['Empresa'],
      'pedido' => (int) $row['Pedido'],
      'cliente' => $row['Cliente'],
      'razonSocial' => $row['RazonSocial'] ?? null,
      'nif' => isset($row['NIF']) ? trim((string) $row['NIF']) : null,
      'fecha' => isset($row['Fecha']) && $row['Fecha'] ? date('c', strtotime((string) $row['Fecha'])) : null,
      'estado' => $row['Estado'],
      'situacion' => $row['Situacion'],
      'situacionLabel' => $actualizado ? 'CERRADO' : 'ABIERTO',
      'impreso' => (bool) ($row['Impreso'] ?? false),
      'importe' => (float) ($row['Importe'] ?? 0),
      'actualizado' => $actualizado,
      'puesto' => isset($row['Puesto']) ? trim((string) $row['Puesto']) : null,
      'vendedor' => isset($row['Vendedor']) ? trim((string) $row['Vendedor']) : null,
      'suPedido' => isset($row['SuPedido']) ? trim((string) $row['SuPedido']) : null,
      'codigoPostalEnvio' => isset($row['CodigoPostalEnvio']) ? trim((string) $row['CodigoPostalEnvio']) : '',
    ];
  }

  /**
   * Liquidación de comisiones del jardinero: porcentaje sobre el total del albarán.
   *
   * @param array<string, mixed> $query
   * @return array{items: list<array<string, mixed>>, totalComision: float}
   */
  public function liquidarComisiones(array $query): array
  {
    $where = ["ISNULL(c.PjeComision, 0) <> 0", "ISNULL(c.Comisionista, '') <> ''"];
    $params = [];
    if ($this->fechaIsoValida($query['fechaDesde'] ?? null)) {
      $where[] = 'c.Fecha >= CONVERT(datetime, :desde, 120)';
      $params['desde'] = substr((string) $query['fechaDesde'], 0, 10) . ' 00:00:00';
    }
    if ($this->fechaIsoValida($query['fechaHasta'] ?? null)) {
      $where[] = 'c.Fecha <= CONVERT(datetime, :hasta, 120)';
      $params['hasta'] = substr((string) $query['fechaHasta'], 0, 10) . ' 23:59:59';
    }
    if (!empty($query['empresa'])) {
      $where[] = 'c.Empresa = :empresa';
      $params['empresa'] = $query['empresa'];
    }
    $comisionista = trim((string) ($query['comisionista'] ?? ''));
    if ($comisionista !== '') {
      $where[] = 'c.Comisionista LIKE :comisionista';
      $params['comisionista'] = '%' . $comisionista . '%';
    }
    $sql = 'SELECT TOP 2000 c.Empresa, c.Tipo, c.Albaran, c.Fecha, c.Cliente, c.RazonSocial,
              c.ClienteFinal, c.Comisionista, c.PjeComision, c.Importe
            FROM AlbaranesVentasCab c
            WHERE ' . implode(' AND ', $where) . '
            ORDER BY c.Comisionista, c.Fecha, c.Albaran';
    $stmt = $this->pdo->prepare($sql);
    $stmt->execute($params);
    $items = [];
    $total = 0.0;
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
      $importe = (float) ($row['Importe'] ?? 0);
      $pje = (float) ($row['PjeComision'] ?? 0);
      $comision = round($importe * $pje / 100, 2);
      $total += $comision;
      $fecha = $row['Fecha'] ?? null;
      $items[] = [
        'empresa' => trim((string) $row['Empresa']),
        'tipo' => trim((string) $row['Tipo']),
        'albaran' => (int) $row['Albaran'],
        'fecha' => $fecha ? date('Y-m-d', strtotime((string) $fecha)) : '',
        'cliente' => trim((string) ($row['Cliente'] ?? '')),
        'razonSocial' => trim((string) ($row['RazonSocial'] ?? '')),
        'clienteFinal' => trim((string) ($row['ClienteFinal'] ?? '')),
        'comisionista' => trim((string) ($row['Comisionista'] ?? '')),
        'pjeComision' => $pje,
        'importe' => round($importe, 2),
        'comision' => $comision,
      ];
    }

    return ['items' => $items, 'totalComision' => round($total, 2)];
  }

  /**
   * Añade a cada línea el PVP vigente del artículo (Articulos.PrecioVen1).
   * Solo lectura: el pedido no guarda PrecioTarifa; sirve para imprimir con Tarifa 1.
   *
   * @param list<array<string, mixed>> $lineas
   */
  private function anexarPrecioTarifa(array &$lineas): void
  {
    $precios = PvpArticulos::porCodigo(
      $this->pdo,
      array_map(static fn (array $lin): string => (string) ($lin['articulo'] ?? ''), $lineas)
    );

    foreach ($lineas as &$lin) {
      $art = trim((string) ($lin['articulo'] ?? ''));
      $lin['precioTarifa'] = $precios[$art] ?? 0.0;
    }
    unset($lin);
  }

  /** @param array<string, mixed> $lin */
  private function mapLinea(array $lin): array
  {
    $pedida = (float) ($lin['CantidadPedida'] ?? 0);
    $servida = (float) ($lin['CantidadServida'] ?? 0);
    $aServir = (float) ($lin['CantidadaServir'] ?? 0);
    return [
      'nroLin' => (int) $lin['NroLin'],
      'articulo' => $lin['Articulo'],
      'descripcion' => $lin['Descripcion'] ?? null,
      'cantidadPedida' => $pedida,
      'cantidadServida' => $servida,
      'cantidadAServir' => $aServir,
      'pendiente' => round(max(0, $pedida - $servida), 4),
      'precio' => (float) ($lin['Precio'] ?? 0),
      'pjeDto' => (float) ($lin['PjeDto'] ?? 0),
      'importe' => (float) ($lin['Importe'] ?? 0),
      'pjeIva' => (float) ($lin['PjeIva'] ?? 0),
      'pjeRec' => (float) ($lin['PjeRec'] ?? 0),
      'zona' => $lin['Zona'] ?? null,
      'loteVenta' => isset($lin['LoteVenta']) ? (string) $lin['LoteVenta'] : null,
      'anotacion' => isset($lin['Anotacion']) ? trim((string) $lin['Anotacion']) : '',
      'transportista' => isset($lin['Transportista']) ? trim((string) $lin['Transportista']) : '',
    ];
  }

  private function fechaIsoValida($value): bool
  {
    if ($value === null || $value === '') {
      return false;
    }
    return (bool) preg_match('/^\d{4}-\d{2}-\d{2}/', (string) $value);
  }
}
