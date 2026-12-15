<?php

declare(strict_types=1);

namespace Descartes\Api\Controllers;

use Descartes\Api\Http\ErrorResponse;
use Descartes\Api\Services\Listados\AnaliticaComercialService;
use Descartes\Api\Services\Listados\AnaliticaFinancieraService;
use Descartes\Api\Services\Utilidades\ControlHorarioService;
use Descartes\Api\Services\Listados\ClientesListadoService;
use Descartes\Api\Services\Listados\ComisionesAlbaranListadoService;
use Descartes\Api\Services\Listados\ComisionesPedidoListadoService;
use Descartes\Api\Services\Listados\PedidosPendientesEntregaService;
use Descartes\Api\Services\Listados\DetalleVentasListadoService;
use Descartes\Api\Services\Listados\ExtractoClientesListadoService;
use Descartes\Api\Services\Listados\InformeIvaListadoService;
use Descartes\Api\Services\Listados\InformeTicketsListadoService;
use Descartes\Api\Services\Listados\StockListadoService;
use Descartes\Api\Services\Listados\StockMinimosListadoService;
use InvalidArgumentException;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Log\LoggerInterface;

final class ListadosController
{
  private StockListadoService $stock;
  private StockMinimosListadoService $stockMinimos;
  private InformeIvaListadoService $informeIva;
  private InformeTicketsListadoService $informeTickets;
  private ExtractoClientesListadoService $extractoClientes;
  private DetalleVentasListadoService $detalleVentas;
  private ComisionesPedidoListadoService $comisionesPedido;
  private ClientesListadoService $clientesListado;
  private ComisionesAlbaranListadoService $comisionesAlbaran;
  private PedidosPendientesEntregaService $pendientesEntrega;
  private AnaliticaComercialService $analitica;
  private AnaliticaFinancieraService $financiera;
  private ControlHorarioService $controlHorario;
  private LoggerInterface $logger;

  public function __construct(
    StockListadoService $stock,
    StockMinimosListadoService $stockMinimos,
    InformeIvaListadoService $informeIva,
    InformeTicketsListadoService $informeTickets,
    ExtractoClientesListadoService $extractoClientes,
    DetalleVentasListadoService $detalleVentas,
    ComisionesPedidoListadoService $comisionesPedido,
    ClientesListadoService $clientesListado,
    ComisionesAlbaranListadoService $comisionesAlbaran,
    PedidosPendientesEntregaService $pendientesEntrega,
    AnaliticaComercialService $analitica,
    AnaliticaFinancieraService $financiera,
    ControlHorarioService $controlHorario,
    LoggerInterface $logger
  ) {
    $this->comisionesAlbaran = $comisionesAlbaran;
    $this->pendientesEntrega = $pendientesEntrega;
    $this->analitica = $analitica;
    $this->financiera = $financiera;
    $this->controlHorario = $controlHorario;
    $this->stock = $stock;
    $this->stockMinimos = $stockMinimos;
    $this->informeIva = $informeIva;
    $this->informeTickets = $informeTickets;
    $this->extractoClientes = $extractoClientes;
    $this->detalleVentas = $detalleVentas;
    $this->comisionesPedido = $comisionesPedido;
    $this->clientesListado = $clientesListado;
    $this->logger = $logger;
  }

  public function listClientes(Request $request, Response $response): Response
  {
    try {
      return $this->json($response, 200, $this->clientesListado->generar($request->getQueryParams()));
    } catch (InvalidArgumentException $e) {
      return ErrorResponse::json($response, 400, $e->getMessage(), 'VALIDACION');
    } catch (\Throwable $e) {
      $this->logger->error('listados.clientes', ['error' => $e->getMessage()]);

      return ErrorResponse::json($response, 500, 'No se pudo generar el informe de clientes', 'ERROR_INTERNO');
    }
  }

  public function listStock(Request $request, Response $response): Response
  {
    try {
      return $this->json($response, 200, $this->stock->generar($request->getQueryParams()));
    } catch (InvalidArgumentException $e) {
      return ErrorResponse::json($response, 400, $e->getMessage(), 'VALIDACION');
    } catch (\Throwable $e) {
      $this->logger->error('listados.stock', ['error' => $e->getMessage()]);

      return ErrorResponse::json($response, 500, 'No se pudo generar el listado de stock', 'ERROR_INTERNO');
    }
  }

  public function listStockMinimos(Request $request, Response $response): Response
  {
    try {
      return $this->json($response, 200, $this->stockMinimos->generar($request->getQueryParams()));
    } catch (\Throwable $e) {
      $this->logger->error('listados.stock-minimos', ['error' => $e->getMessage()]);

      return ErrorResponse::json($response, 500, 'No se pudo generar el listado de stock bajo mínimos', 'ERROR_INTERNO');
    }
  }

  public function listInformeIva(Request $request, Response $response): Response
  {
    try {
      return $this->json($response, 200, $this->informeIva->generar($request->getQueryParams()));
    } catch (InvalidArgumentException $e) {
      return ErrorResponse::json($response, 400, $e->getMessage(), 'VALIDACION');
    } catch (\Throwable $e) {
      $this->logger->error('listados.informe-iva', ['error' => $e->getMessage()]);

      return ErrorResponse::json($response, 500, 'No se pudo generar el informe de IVA', 'ERROR_INTERNO');
    }
  }

  public function pdfInformeIva(Request $request, Response $response): Response
  {
    $body = (array) json_decode((string) $request->getBody(), true);
    try {
      $pdf = $this->informeIva->informePdf($body !== [] ? $body : $request->getQueryParams());
      $response->getBody()->write($pdf);

      return $response
        ->withHeader('Content-Type', 'application/pdf')
        ->withHeader('Content-Disposition', 'attachment; filename="informe-iva.pdf"')
        ->withHeader('Content-Length', (string) strlen($pdf))
        ->withStatus(200);
    } catch (InvalidArgumentException $e) {
      return ErrorResponse::json($response, 400, $e->getMessage(), 'VALIDACION');
    } catch (\Throwable $e) {
      $this->logger->error('listados.informe-iva.pdf', ['error' => $e->getMessage()]);

      return ErrorResponse::json($response, 500, 'No se pudo generar el PDF del informe de IVA', 'ERROR_INTERNO');
    }
  }

  public function listInformeTickets(Request $request, Response $response): Response
  {
    try {
      return $this->json($response, 200, $this->informeTickets->generar($request->getQueryParams()));
    } catch (InvalidArgumentException $e) {
      return ErrorResponse::json($response, 400, $e->getMessage(), 'VALIDACION');
    } catch (\Throwable $e) {
      $this->logger->error('listados.informe-tickets', ['error' => $e->getMessage()]);

      return ErrorResponse::json($response, 500, 'No se pudo generar el informe de tickets', 'ERROR_INTERNO');
    }
  }

  public function listExtractoClientes(Request $request, Response $response): Response
  {
    try {
      return $this->json($response, 200, $this->extractoClientes->generar($request->getQueryParams()));
    } catch (InvalidArgumentException $e) {
      return ErrorResponse::json($response, 400, $e->getMessage(), 'VALIDACION');
    } catch (\Throwable $e) {
      $this->logger->error('listados.extracto-clientes', ['error' => $e->getMessage()]);

      return ErrorResponse::json($response, 500, 'No se pudo generar el extracto de clientes', 'ERROR_INTERNO');
    }
  }

  public function listDetalleVentas(Request $request, Response $response): Response
  {
    try {
      return $this->json($response, 200, $this->detalleVentas->generar($request->getQueryParams()));
    } catch (InvalidArgumentException $e) {
      return ErrorResponse::json($response, 400, $e->getMessage(), 'VALIDACION');
    } catch (\Throwable $e) {
      $this->logger->error('listados.detalle-ventas', ['error' => $e->getMessage()]);

      return ErrorResponse::json($response, 500, 'No se pudo generar el detalle de ventas', 'ERROR_INTERNO');
    }
  }

  public function listComisionesProveedor(Request $request, Response $response): Response
  {
    try {
      return $this->json($response, 200, $this->comisionesPedido->proveedor($request->getQueryParams()));
    } catch (InvalidArgumentException $e) {
      return ErrorResponse::json($response, 400, $e->getMessage(), 'VALIDACION');
    } catch (\Throwable $e) {
      $this->logger->error('listados.comisiones-proveedor', ['error' => $e->getMessage()]);

      return ErrorResponse::json($response, 500, 'No se pudo generar el informe de comisiones de proveedor', 'ERROR_INTERNO');
    }
  }

  public function listComisionesTrabajadores(Request $request, Response $response): Response
  {
    try {
      return $this->json($response, 200, $this->comisionesPedido->trabajadores($request->getQueryParams()));
    } catch (InvalidArgumentException $e) {
      return ErrorResponse::json($response, 400, $e->getMessage(), 'VALIDACION');
    } catch (\Throwable $e) {
      $this->logger->error('listados.comisiones-trabajadores', ['error' => $e->getMessage()]);

      return ErrorResponse::json($response, 500, 'No se pudo generar el informe de comisiones de trabajadores', 'ERROR_INTERNO');
    }
  }

  public function listComisionesAlbaranes(Request $request, Response $response): Response
  {
    try {
      return $this->json($response, 200, $this->comisionesAlbaran->generar($request->getQueryParams()));
    } catch (InvalidArgumentException $e) {
      return ErrorResponse::json($response, 400, $e->getMessage(), 'VALIDACION');
    } catch (\Throwable $e) {
      $this->logger->error('listados.comisiones-albaranes', ['error' => $e->getMessage()]);

      return ErrorResponse::json($response, 500, 'No se pudo generar el informe de comisiones por albarán', 'ERROR_INTERNO');
    }
  }

  public function listPedidosPendientesEntrega(Request $request, Response $response): Response
  {
    try {
      return $this->json($response, 200, $this->pendientesEntrega->listar($request->getQueryParams()));
    } catch (InvalidArgumentException $e) {
      return ErrorResponse::json($response, 400, $e->getMessage(), 'VALIDACION');
    } catch (\Throwable $e) {
      $this->logger->error('listados.pendientes-entrega', ['error' => $e->getMessage()]);

      return ErrorResponse::json($response, 500, 'No se pudo generar el listado de pedidos pendientes de entrega', 'ERROR_INTERNO');
    }
  }

  /** @param array{empresa: string, pedido: string} $args */
  public function detallePedidoPendienteEntrega(Request $request, Response $response, array $args): Response
  {
    try {
      $detalle = $this->pendientesEntrega->detalle((string) $args['empresa'], (int) $args['pedido']);
      if ($detalle === null) {
        return ErrorResponse::json($response, 404, 'Pedido no encontrado', 'NO_ENCONTRADO');
      }

      return $this->json($response, 200, $detalle);
    } catch (\Throwable $e) {
      $this->logger->error('listados.pendientes-entrega.detalle', ['error' => $e->getMessage()]);

      return ErrorResponse::json($response, 500, 'No se pudo obtener el detalle del pedido', 'ERROR_INTERNO');
    }
  }

  public function listClientesSegmentacion(Request $request, Response $response): Response
  {
    try {
      return $this->json($response, 200, $this->analitica->segmentacionClientes($request->getQueryParams()));
    } catch (\Throwable $e) {
      $this->logger->error('listados.clientes-segmentacion', ['error' => $e->getMessage()]);
      return ErrorResponse::json($response, 500, 'No se pudo generar la segmentación de clientes', 'ERROR_INTERNO');
    }
  }

  public function listStockAnalisis(Request $request, Response $response): Response
  {
    try {
      return $this->json($response, 200, $this->analitica->analisisStock($request->getQueryParams()));
    } catch (\Throwable $e) {
      $this->logger->error('listados.stock-analisis', ['error' => $e->getMessage()]);
      return ErrorResponse::json($response, 500, 'No se pudo generar el análisis de stock', 'ERROR_INTERNO');
    }
  }

  public function listComparativaVentas(Request $request, Response $response): Response
  {
    try {
      return $this->json($response, 200, $this->analitica->comparativaVentas($request->getQueryParams()));
    } catch (\Throwable $e) {
      $this->logger->error('listados.comparativa-ventas', ['error' => $e->getMessage()]);
      return ErrorResponse::json($response, 500, 'No se pudo generar la comparativa de ventas', 'ERROR_INTERNO');
    }
  }

  public function listCobrosPagosFormaPago(Request $request, Response $response): Response
  {
    try {
      return $this->json($response, 200, $this->financiera->cobrosPagosFormaPago($request->getQueryParams()));
    } catch (\Throwable $e) {
      $this->logger->error('listados.cobros-pagos-forma-pago', ['error' => $e->getMessage()]);
      return ErrorResponse::json($response, 500, 'No se pudo generar el listado de cobros por forma de pago', 'ERROR_INTERNO');
    }
  }

  public function listComparativaContable(Request $request, Response $response): Response
  {
    try {
      return $this->json($response, 200, $this->financiera->comparativaContable($request->getQueryParams()));
    } catch (\Throwable $e) {
      $this->logger->error('listados.comparativa-contable', ['error' => $e->getMessage()]);
      return ErrorResponse::json($response, 500, 'No se pudo generar la comparativa contable', 'ERROR_INTERNO');
    }
  }

  public function cuadroMandoFinanciero(Request $request, Response $response): Response
  {
    try {
      return $this->json($response, 200, $this->financiera->cuadroMando($request->getQueryParams()));
    } catch (\Throwable $e) {
      $this->logger->error('listados.cuadro-mando-financiero', ['error' => $e->getMessage()]);
      return ErrorResponse::json($response, 500, 'No se pudo generar el cuadro de mando financiero', 'ERROR_INTERNO');
    }
  }

  public function conciliarNorma43(Request $request, Response $response): Response
  {
    try {
      $body = (array) ($request->getParsedBody() ?? []);
      $contenido = (string) ($body['contenido'] ?? '');
      $margenDias = (int) ($body['margenDias'] ?? 5);
      if (trim($contenido) === '') {
        return ErrorResponse::json($response, 400, 'Debe adjuntar el contenido del fichero Norma 43', 'VALIDACION');
      }
      return $this->json($response, 200, $this->financiera->conciliarNorma43($contenido, $margenDias));
    } catch (\Throwable $e) {
      $this->logger->error('listados.conciliacion-norma43', ['error' => $e->getMessage()]);
      return ErrorResponse::json($response, 500, 'No se pudo procesar el fichero Norma 43', 'ERROR_INTERNO');
    }
  }

  public function calcularAmortizacion(Request $request, Response $response): Response
  {
    try {
      $body = (array) ($request->getParsedBody() ?? []);
      return $this->json($response, 200, $this->financiera->calcularAmortizacion($body));
    } catch (\Throwable $e) {
      $this->logger->error('listados.amortizaciones-calcular', ['error' => $e->getMessage()]);
      return ErrorResponse::json($response, 500, 'No se pudo calcular el cuadro de amortización', 'ERROR_INTERNO');
    }
  }

  public function estadoControlHorario(Request $request, Response $response): Response
  {
    try {
      $q = $request->getQueryParams();
      $vendedor = (string) ($q['vendedor'] ?? '');
      return $this->json($response, 200, $this->controlHorario->estado($vendedor));
    } catch (\Throwable $e) {
      $this->logger->error('control-horario.estado', ['error' => $e->getMessage()]);
      return ErrorResponse::json($response, 500, 'No se pudo consultar el estado de fichaje', 'ERROR_INTERNO');
    }
  }

  public function entradaControlHorario(Request $request, Response $response): Response
  {
    try {
      $body = (array) ($request->getParsedBody() ?? []);
      $res = $this->controlHorario->ficharEntrada(
        (string) ($body['vendedor'] ?? ''),
        (string) ($body['observaciones'] ?? '')
      );
      return $this->json($response, 201, $res);
    } catch (\RuntimeException $e) {
      $code = $e->getCode() >= 400 && $e->getCode() < 500 ? $e->getCode() : 400;
      return ErrorResponse::json($response, $code, $e->getMessage(), 'VALIDACION');
    } catch (\Throwable $e) {
      $this->logger->error('control-horario.entrada', ['error' => $e->getMessage()]);
      return ErrorResponse::json($response, 500, 'No se pudo registrar el fichaje de entrada', 'ERROR_INTERNO');
    }
  }

  public function salidaControlHorario(Request $request, Response $response): Response
  {
    try {
      $body = (array) ($request->getParsedBody() ?? []);
      $res = $this->controlHorario->ficharSalida(
        (string) ($body['vendedor'] ?? ''),
        (string) ($body['observacionesSalida'] ?? '')
      );
      return $this->json($response, 200, $res);
    } catch (\RuntimeException $e) {
      $code = $e->getCode() >= 400 && $e->getCode() < 500 ? $e->getCode() : 400;
      return ErrorResponse::json($response, $code, $e->getMessage(), 'VALIDACION');
    } catch (\Throwable $e) {
      $this->logger->error('control-horario.salida', ['error' => $e->getMessage()]);
      return ErrorResponse::json($response, 500, 'No se pudo registrar el fichaje de salida', 'ERROR_INTERNO');
    }
  }

  public function listControlHorario(Request $request, Response $response): Response
  {
    try {
      return $this->json($response, 200, $this->controlHorario->listado($request->getQueryParams()));
    } catch (\Throwable $e) {
      $this->logger->error('control-horario.listado', ['error' => $e->getMessage()]);
      return ErrorResponse::json($response, 500, 'No se pudo consultar el registro de jornadas', 'ERROR_INTERNO');
    }
  }

  /** @param array<string, mixed>|list<mixed> $payload */
  private function json(Response $response, int $status, $payload): Response
  {
    $response->getBody()->write((string) json_encode($payload, JSON_UNESCAPED_UNICODE));
    return $response->withHeader('Content-Type', 'application/json; charset=utf-8')->withStatus($status);
  }
}
