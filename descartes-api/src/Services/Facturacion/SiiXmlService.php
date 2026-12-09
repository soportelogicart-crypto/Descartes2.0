<?php

declare(strict_types=1);

namespace Descartes\Api\Services\Facturacion;

use Descartes\Api\Services\EmpresaDocumentoService;
use Descartes\Api\Services\Instalacion\MejorasGestionSchema;
use DOMDocument;
use DOMElement;
use InvalidArgumentException;
use PDO;
use RuntimeException;

/**
 * Preparación de facturas emitidas para el SII (Suministro Inmediato de Información de la AEAT).
 *
 * ALCANCE: solo GENERA y VALIDA el XML y lo registra en `SiiRegistros`. No lo envía a la AEAT: un
 * registro `generado` significa "XML preparado y válido contra el esquema oficial", nunca "presentado".
 *
 * - Siempre trabaja para UNA empresa (la que emite la factura, `Facturas.Empresa`): el titular, el NIF
 *   del emisor y la numeración salen de esa empresa y nunca se mezclan facturas de empresas distintas.
 * - El XML se valida contra los XSD oficiales de la AEAT (`resources/sii`, versión 1.1) antes de guardarlo.
 * - Los abonos (`FacturaTipo = 'A'`, importes negativos) se comunican como rectificativas por diferencias
 *   (R1, TipoRectificativa `I`), con la factura rectificada si consta en `FirmaFacturaAnterior`.
 * - Una factura solo puede tener un registro por tipo de comunicación (clave primaria): no se duplica.
 *
 * Criterios fiscales por defecto (revisables por quien lleve la contabilidad):
 * - Clave de régimen `01` (régimen general) y descripción fija de la operación.
 * - Tramo con IVA > 0 → sujeta y no exenta (S1; S2 si la factura es de inversión del sujeto pasivo).
 * - Tramo con IVA 0 y base ≠ 0 → sujeta y exenta: E6 (otros) a cliente español, E5 (art. 25) a
 *   cliente de otro país de la UE y E2 (art. 21) al resto.
 */
final class SiiXmlService
{
  public const NS_LR = 'https://www2.agenciatributaria.gob.es/static_files/common/internet/dep/aplicaciones/es/aeat/ssii/fact/ws/SuministroLR.xsd';
  public const NS_SII = 'https://www2.agenciatributaria.gob.es/static_files/common/internet/dep/aplicaciones/es/aeat/ssii/fact/ws/SuministroInformacion.xsd';
  public const VERSION_SII = '1.1';
  public const MAX_REGISTROS_LOTE = 10000;
  private const MAX_PENDIENTES = 5000;
  private const TOLERANCIA_TOTAL = 0.10;
  private const DESCRIPCION_VENTA = 'Venta de mercancías';
  private const DESCRIPCION_ABONO = 'Rectificación de venta de mercancías';

  /** Países de la UE (ISO 3166-1 alpha-2), sin España. */
  private const PAISES_UE = [
    'AT', 'BE', 'BG', 'CY', 'CZ', 'DE', 'DK', 'EE', 'FI', 'FR', 'GR', 'HR', 'HU', 'IE', 'IT',
    'LT', 'LU', 'LV', 'MT', 'NL', 'PL', 'PT', 'RO', 'SE', 'SI', 'SK',
  ];

  /** Nombres habituales → ISO, por si la tabla Paises no cubre el nombre escrito en el cliente. */
  private const NOMBRES_PAIS = [
    'ESPANA' => 'ES', 'SPAIN' => 'ES', 'FRANCIA' => 'FR', 'FRANCE' => 'FR', 'PORTUGAL' => 'PT',
    'ITALIA' => 'IT', 'ITALY' => 'IT', 'ALEMANIA' => 'DE', 'GERMANY' => 'DE', 'HOLANDA' => 'NL',
    'PAISES BAJOS' => 'NL', 'NETHERLANDS' => 'NL', 'BELGICA' => 'BE', 'BELGIUM' => 'BE',
    'REINO UNIDO' => 'GB', 'UNITED KINGDOM' => 'GB', 'ANDORRA' => 'AD', 'SUIZA' => 'CH',
    'SWITZERLAND' => 'CH', 'IRLANDA' => 'IE', 'IRELAND' => 'IE', 'LUXEMBURGO' => 'LU',
    'AUSTRIA' => 'AT', 'POLONIA' => 'PL', 'MARRUECOS' => 'MA', 'ESTADOS UNIDOS' => 'US',
  ];

  private PDO $pdo;
  private EmpresaDocumentoService $empresas;
  private string $rutaXsd;

  /** @var array<string, string>|null nombre normalizado → ISO */
  private ?array $mapaPaises = null;

  public function __construct(PDO $pdo, EmpresaDocumentoService $empresas)
  {
    $this->pdo = $pdo;
    $this->empresas = $empresas;
    $this->rutaXsd = dirname(__DIR__, 3) . '/resources/sii/SuministroLR.xsd';
    MejorasGestionSchema::asegurar($pdo);
  }

  // ------------------------------------------------------------------------------------------
  // Consultas
  // ------------------------------------------------------------------------------------------

  /**
   * Facturas pendientes (sin registro) y registros ya generados de una empresa y periodo.
   *
   * @param array<string, mixed> $q empresa (obligatoria), ejercicio (obligatorio), periodo ('01'..'12' o vacío = todo el año)
   * @return array<string, mixed>
   */
  public function listar(array $q): array
  {
    [$empresa, $ejercicio, $periodo] = $this->parametrosPeriodo($q);
    $titular = $this->titular($empresa);
    [$desde, $hasta] = $this->rangoFechas($ejercicio, $periodo);

    $filas = $this->facturasPendientes($empresa, $desde, $hasta, null);
    $truncado = count($filas) > self::MAX_PENDIENTES;
    $filas = array_slice($filas, 0, self::MAX_PENDIENTES);

    $ctx = $this->contexto($empresa, $filas);
    $pendientes = [];
    foreach ($filas as $f) {
      $errores = [];
      try {
        $this->construirDatos($f, $titular, $ctx, $errores);
      } catch (\Throwable $e) {
        $errores[] = $e->getMessage();
      }
      $pendientes[] = $this->resumenFactura($f, $ctx) + ['errores' => $errores];
    }

    return [
      'empresa' => $empresa,
      'ejercicio' => $ejercicio,
      'periodo' => $periodo,
      'titular' => [
        'nif' => $titular['nif'],
        'nombre' => $titular['nombre'],
        'errores' => $titular['errores'],
      ],
      'pendientes' => $pendientes,
      'truncado' => $truncado,
      'registros' => $this->listarRegistros($empresa, $ejercicio, $periodo),
    ];
  }

  /** @return list<array<string, mixed>> */
  public function listarRegistros(string $empresa, int $ejercicio, string $periodo): array
  {
    $sql = "SELECT RTRIM(Empresa) AS empresa, RTRIM(FacturaTipo) AS facturaTipo, Factura AS factura,
                   RTRIM(TipoComunicacion) AS tipoComunicacion, RTRIM(Estado) AS estado, Ejercicio AS ejercicio,
                   RTRIM(Periodo) AS periodo, RTRIM(NumSerieFactura) AS numSerie, FechaFactura AS fecha,
                   RTRIM(ISNULL(NifContraparte, '')) AS nifContraparte, ImporteTotal AS importe,
                   RTRIM(ISNULL(Huella, '')) AS huella, RTRIM(ISNULL(Usuario, '')) AS usuario,
                   FechaGeneracion AS fechaGeneracion
            FROM SiiRegistros
            WHERE RTRIM(Empresa) = :e AND Ejercicio = :y";
    $params = ['e' => $empresa, 'y' => $ejercicio];
    if ($periodo !== '') {
      $sql .= ' AND RTRIM(Periodo) = :p';
      $params['p'] = $periodo;
    }
    $sql .= ' ORDER BY FechaFactura, FacturaTipo, Factura';
    $st = $this->pdo->prepare($sql);
    $st->execute($params);
    $out = [];
    while (($r = $st->fetch(PDO::FETCH_ASSOC)) !== false) {
      $out[] = [
        'empresa' => (string) $r['empresa'],
        'facturaTipo' => (string) $r['facturaTipo'],
        'factura' => (int) $r['factura'],
        'tipoComunicacion' => (string) $r['tipoComunicacion'],
        'estado' => (string) $r['estado'],
        'ejercicio' => (int) $r['ejercicio'],
        'periodo' => (string) $r['periodo'],
        'numSerie' => (string) $r['numSerie'],
        'fecha' => $r['fecha'] !== null ? substr((string) $r['fecha'], 0, 10) : null,
        'nifContraparte' => (string) $r['nifContraparte'],
        'importe' => round((float) $r['importe'], 2),
        'huella' => (string) $r['huella'],
        'usuario' => (string) $r['usuario'],
        'fechaGeneracion' => $r['fechaGeneracion'] !== null ? substr((string) $r['fechaGeneracion'], 0, 19) : null,
      ];
    }
    $st->closeCursor();

    return $out;
  }

  // ------------------------------------------------------------------------------------------
  // Generación
  // ------------------------------------------------------------------------------------------

  /**
   * Genera y valida el XML de las facturas pendientes (o de las indicadas) y las registra como `generado`.
   * Las facturas con errores no se registran: se devuelven con sus mensajes y siguen pendientes.
   *
   * @param array<string, mixed> $body empresa, ejercicio, periodo, facturas?: [{facturaTipo, factura}], regenerar?: bool
   * @return array<string, mixed>
   */
  public function generar(array $body): array
  {
    [$empresa, $ejercicio, $periodo] = $this->parametrosPeriodo($body);
    $regenerar = !empty($body['regenerar']);
    $titular = $this->titular($empresa);
    if ($titular['errores'] !== []) {
      throw new InvalidArgumentException(implode(' ', $titular['errores']));
    }
    [$desde, $hasta] = $this->rangoFechas($ejercicio, $periodo);

    $seleccion = null;
    if (isset($body['facturas']) && is_array($body['facturas']) && $body['facturas'] !== []) {
      $seleccion = [];
      foreach ($body['facturas'] as $f) {
        if (!is_array($f)) {
          continue;
        }
        $tipo = strtoupper(trim((string) ($f['facturaTipo'] ?? '')));
        $num = (int) ($f['factura'] ?? 0);
        if (($tipo === 'F' || $tipo === 'A') && $num > 0) {
          $seleccion[$tipo . '|' . $num] = true;
        }
      }
      if ($seleccion === []) {
        throw new InvalidArgumentException('Indique facturas válidas (tipo F o A y número)');
      }
    }

    // Con `regenerar` se vuelven a preparar también las ya generadas (nunca las enviadas/aceptadas).
    $filas = $this->facturasPendientes($empresa, $desde, $hasta, $regenerar ? ['generado'] : null);
    if ($seleccion !== null) {
      $filas = array_values(array_filter(
        $filas,
        static fn (array $f): bool => isset($seleccion[strtoupper(trim((string) $f['FacturaTipo'])) . '|' . (int) $f['Factura']])
      ));
    }
    $ctx = $this->contexto($empresa, $filas);

    $validos = [];
    $errores = [];
    foreach ($filas as $f) {
      $msgs = [];
      $datos = null;
      try {
        $datos = $this->construirDatos($f, $titular, $ctx, $msgs);
      } catch (\Throwable $e) {
        $msgs[] = $e->getMessage();
      }
      if ($datos === null || $msgs !== []) {
        $errores[] = $this->resumenFactura($f, $ctx) + ['errores' => $msgs];
        continue;
      }
      $validos[] = ['fila' => $f, 'datos' => $datos];
    }

    // Validación contra el XSD: primero todo junto (rápido); si falla, factura a factura para localizar.
    if ($validos !== []) {
      $validos = $this->validarContraXsd($validos, $titular, $ctx, $errores);
    }

    $generados = 0;
    $regenerados = 0;
    $omitidos = 0;
    $usuario = mb_substr(trim((string) ($_SESSION['usuario']['codigo'] ?? '')), 0, 30);
    $ahora = date('Y-m-d H:i:s');
    $nuevos = [];

    $this->pdo->beginTransaction();
    try {
      foreach ($validos as $v) {
        $f = $v['fila'];
        $d = $v['datos'];
        $xml = $this->documentoUnRegistro($titular, $d)->saveXML();
        $huella = hash('sha256', (string) $xml);
        $tipo = strtoupper(trim((string) $f['FacturaTipo']));
        $num = (int) $f['Factura'];

        $existente = $this->estadoRegistro($empresa, $tipo, $num);
        if ($existente !== null) {
          if ($regenerar && in_array($existente, ['pendiente', 'generado'], true)) {
            $this->actualizarRegistro($empresa, $tipo, $num, $d, $titular, (string) $xml, $huella, $usuario, $ahora);
            $regenerados++;
          } else {
            $omitidos++;
          }
          continue;
        }
        try {
          $this->insertarRegistro($empresa, $tipo, $num, $d, $titular, (string) $xml, $huella, $usuario, $ahora);
          $generados++;
          $nuevos[] = $this->resumenFactura($f, $ctx);
        } catch (\PDOException $e) {
          // Otro proceso lo registró entre la comprobación y el alta: es un duplicado, no se repite.
          $omitidos++;
        }
      }
      $this->pdo->commit();
    } catch (\Throwable $e) {
      if ($this->pdo->inTransaction()) {
        $this->pdo->rollBack();
      }
      throw $e;
    }

    return [
      'empresa' => $empresa,
      'ejercicio' => $ejercicio,
      'periodo' => $periodo,
      'generados' => $generados,
      'regenerados' => $regenerados,
      'omitidos' => $omitidos,
      'conErrores' => count($errores),
      'errores' => $errores,
      'mensaje' => 'XML generado y validado contra el esquema de la AEAT. No se ha enviado nada a la AEAT.',
    ];
  }

  // ------------------------------------------------------------------------------------------
  // Descarga
  // ------------------------------------------------------------------------------------------

  /**
   * XML de lote (`SuministroLRFacturasEmitidas`) con los registros `generado` de una empresa y un mes.
   * Un lote corresponde a un único periodo de liquidación (norma del SII), por eso el mes es obligatorio.
   *
   * @param array<string, mixed> $q empresa, ejercicio, periodo (obligatorio, '01'..'12')
   * @return array{xml: string, filename: string, registros: int}
   */
  public function xmlLote(array $q): array
  {
    [$empresa, $ejercicio, $periodo] = $this->parametrosPeriodo($q);
    if ($periodo === '') {
      throw new InvalidArgumentException('Indique el mes: un envío del SII corresponde a un único periodo de liquidación');
    }
    $titular = $this->titular($empresa);
    if ($titular['errores'] !== []) {
      throw new InvalidArgumentException(implode(' ', $titular['errores']));
    }

    $st = $this->pdo->prepare(
      "SELECT RTRIM(FacturaTipo) AS t, Factura AS n, RTRIM(ISNULL(NifEmisor, '')) AS nifEmisor, Xml AS xml
       FROM SiiRegistros
       WHERE RTRIM(Empresa) = :e AND Ejercicio = :y AND RTRIM(Periodo) = :p
         AND RTRIM(TipoComunicacion) = 'A0' AND RTRIM(Estado) = 'generado'
       ORDER BY FechaFactura, FacturaTipo, Factura"
    );
    $st->execute(['e' => $empresa, 'y' => $ejercicio, 'p' => $periodo]);
    $filas = $st->fetchAll(PDO::FETCH_ASSOC);
    $st->closeCursor();
    if ($filas === []) {
      throw new RuntimeException('No hay registros generados para esa empresa y periodo', 404);
    }
    if (count($filas) > self::MAX_REGISTROS_LOTE) {
      throw new InvalidArgumentException('El lote supera los ' . self::MAX_REGISTROS_LOTE . ' registros que admite el SII');
    }

    $dom = $this->documentoVacio($titular);
    $raiz = $dom->documentElement;
    foreach ($filas as $fila) {
      if (strcasecmp((string) $fila['nifEmisor'], $titular['nif']) !== 0) {
        throw new RuntimeException(
          'La factura ' . $fila['t'] . '-' . $fila['n'] . ' se generó con otro NIF de empresa; vuelva a generarla',
          409
        );
      }
      $origen = new DOMDocument();
      if (!@$origen->loadXML((string) $fila['xml'])) {
        throw new RuntimeException('El XML guardado de la factura ' . $fila['t'] . '-' . $fila['n'] . ' no es legible');
      }
      $nodos = $origen->getElementsByTagNameNS(self::NS_LR, 'RegistroLRFacturasEmitidas');
      if ($nodos->length !== 1) {
        throw new RuntimeException('El XML guardado de la factura ' . $fila['t'] . '-' . $fila['n'] . ' no es válido');
      }
      $raiz->appendChild($dom->importNode($nodos->item(0), true));
    }

    $errores = $this->erroresXsd($dom);
    if ($errores !== []) {
      throw new RuntimeException('El XML del lote no es válido contra el esquema: ' . implode(' | ', array_slice($errores, 0, 5)));
    }

    $dom->formatOutput = true;
    $xml = (string) $dom->saveXML();

    return [
      'xml' => $xml,
      'filename' => 'SII_emitidas_' . $empresa . '_' . $ejercicio . $periodo . '.xml',
      'registros' => count($filas),
    ];
  }

  /**
   * XML guardado de un registro (documento completo con un único registro).
   *
   * @return array{xml: string, filename: string}
   */
  public function xmlRegistro(string $empresa, string $facturaTipo, int $factura): array
  {
    $this->exigirDeclaraSii(trim($empresa));
    $st = $this->pdo->prepare(
      "SELECT Xml AS xml FROM SiiRegistros
       WHERE RTRIM(Empresa) = :e AND RTRIM(FacturaTipo) = :t AND Factura = :n AND RTRIM(TipoComunicacion) = 'A0'"
    );
    $st->execute(['e' => trim($empresa), 't' => strtoupper(trim($facturaTipo)), 'n' => $factura]);
    $xml = $st->fetchColumn();
    $st->closeCursor();
    if ($xml === false || trim((string) $xml) === '') {
      throw new RuntimeException('No hay XML generado para esa factura', 404);
    }

    return [
      'xml' => (string) $xml,
      'filename' => 'SII_emitida_' . trim($empresa) . '_' . strtoupper(trim($facturaTipo)) . $factura . '.xml',
    ];
  }

  // ------------------------------------------------------------------------------------------
  // Construcción de datos (negocio)
  // ------------------------------------------------------------------------------------------

  /**
   * Datos neutros de un registro, ya validados a nivel de negocio.
   *
   * @param array<string, mixed> $f fila de Facturas
   * @param array<string, mixed> $titular
   * @param array<string, mixed> $ctx
   * @param list<string> $errores se añaden aquí los problemas encontrados
   * @return array<string, mixed>|null
   */
  private function construirDatos(array $f, array $titular, array $ctx, array &$errores): ?array
  {
    $tipo = strtoupper(trim((string) $f['FacturaTipo']));
    $num = (int) $f['Factura'];
    $abono = $tipo === 'A';
    $etiqueta = ($abono ? 'Abono ' : 'Factura ') . $num;

    $fecha = $this->fechaDe($f['Fecha'] ?? null);
    if ($fecha === null) {
      $errores[] = "{$etiqueta}: fecha de factura no válida";
      return null;
    }

    // Tramos de IVA (hasta 6): separados en no exentos (IVA > 0) y exentos (IVA 0).
    $sumaTotal = 0.0;
    $noExentos = [];
    $exentosBase = 0.0;
    for ($i = 1; $i <= 6; $i++) {
      $base = round((float) ($f["ImporteBase{$i}"] ?? 0), 2);
      $pje = round((float) ($f["PjeIva{$i}"] ?? 0), 2);
      $iva = round((float) ($f["ImporteIva{$i}"] ?? 0), 2);
      $pjeRec = round((float) ($f["PjeRec{$i}"] ?? 0), 2);
      $rec = round((float) ($f["ImporteRec{$i}"] ?? 0), 2);
      if ($base == 0.0 && $iva == 0.0 && $rec == 0.0) {
        continue;
      }
      $sumaTotal += $base + $iva + $rec;
      if ($pje > 0.0 || $iva != 0.0) {
        $noExentos[] = ['pje' => $pje, 'base' => $base, 'iva' => $iva, 'pjeRec' => $pjeRec, 'rec' => $rec];
      } else {
        $exentosBase += $base;
      }
    }
    if ($noExentos === [] && $exentosBase == 0.0) {
      $errores[] = "{$etiqueta}: la factura no tiene bases imponibles";
      return null;
    }
    $sumaTotal = round($sumaTotal, 2);

    // Cuadre de totales: base + cuotas (+ recargo) debe coincidir con el importe de la factura
    // (o con él más la retención de IRPF, que se resta del cobro pero no de la factura).
    $importe = round((float) ($f['Importe'] ?? 0), 2);
    $retencion = round(abs((float) ($f['ImpRetIrpf'] ?? 0)), 2);
    $cuadra = abs($sumaTotal - $importe) <= self::TOLERANCIA_TOTAL
      || ($retencion > 0 && abs(($sumaTotal - ($sumaTotal < 0 ? -$retencion : $retencion)) - $importe) <= self::TOLERANCIA_TOTAL);
    if (!$cuadra) {
      $errores[] = sprintf(
        '%s: los totales no cuadran (bases + cuotas = %s, importe de la factura = %s)',
        $etiqueta,
        number_format($sumaTotal, 2, '.', ''),
        number_format($importe, 2, '.', '')
      );
    }

    // Cliente (contraparte).
    $codCliente = trim((string) ($f['Cliente'] ?? ''));
    $cli = $ctx['clientes'][$codCliente] ?? null;
    $contraparte = null;
    $pais = 'ES';
    if ($cli === null) {
      $errores[] = "{$etiqueta}: el cliente '{$codCliente}' no existe";
    } else {
      $contraparte = $this->contraparte($cli, $etiqueta, $errores, $pais);
    }

    $causa = $pais === 'ES' ? 'E6' : (in_array($pais, self::PAISES_UE, true) ? 'E5' : 'E2');

    // Factura rectificada (abonos).
    $rectificada = null;
    if ($abono) {
      $ref = trim((string) ($f['FirmaFacturaAnterior'] ?? ''));
      if (preg_match('/^RECT:([FA])\/(\d+)$/', $ref, $m) === 1) {
        $tipoOrigen = $m[1];
        $numOrigen = (int) $m[2];
        $origen = $ctx['rectificadas'][$tipoOrigen . '|' . $numOrigen] ?? null;
        if ($origen === null) {
          $errores[] = "{$etiqueta}: la factura que rectifica ({$tipoOrigen}/{$numOrigen}) no existe en la empresa";
        } else {
          $fechaOrigen = $this->fechaDe($origen);
          if ($fechaOrigen === null) {
            $errores[] = "{$etiqueta}: la factura rectificada tiene una fecha no válida";
          } else {
            $rectificada = [
              'numSerie' => $this->numSerie($tipoOrigen, $numOrigen, $ctx['empresa']),
              'fecha' => $fechaOrigen['sii'],
            ];
          }
        }
      }
    }

    if ($errores !== []) {
      return null;
    }

    return [
      'tipo' => $tipo,
      'factura' => $num,
      'abono' => $abono,
      'numSerie' => $this->numSerie($tipo, $num, $ctx['empresa']),
      'fecha' => $fecha['sii'],
      'fechaSql' => $fecha['sql'],
      'ejercicio' => $fecha['anio'],
      'periodo' => $fecha['mes'],
      'importeTotal' => $sumaTotal,
      'sujetoPasivo' => !empty($f['SujetoPasivo']),
      'noExentos' => $noExentos,
      'exentoBase' => round($exentosBase, 2),
      'causaExencion' => $causa,
      'contraparte' => $contraparte,
      'rectificada' => $rectificada,
      'descripcion' => $abono ? self::DESCRIPCION_ABONO : self::DESCRIPCION_VENTA,
    ];
  }

  /**
   * @param array<string, mixed> $cli
   * @param list<string> $errores
   * @return array<string, mixed>|null
   */
  private function contraparte(array $cli, string $etiqueta, array &$errores, string &$pais): ?array
  {
    $nombre = trim((string) ($cli['RazonSocial'] ?? ''));
    $nif = $this->normalizarNif((string) ($cli['NIF'] ?? ''));
    $iso = $this->codigoPais($cli);
    if ($iso === null) {
      $errores[] = $etiqueta . ': no se reconoce el país del cliente ('
        . trim((string) ($cli['Pais'] ?? '')) . '); indique un país válido en la ficha del cliente';
      $iso = 'ES';
    }
    $pais = $iso;
    if ($nombre === '') {
      $errores[] = "{$etiqueta}: el cliente no tiene razón social";
    }
    if ($nif === '') {
      $errores[] = "{$etiqueta}: el cliente no tiene NIF / identificador fiscal";
      return null;
    }
    $nombre = mb_substr($nombre, 0, 120);

    if ($iso === 'ES') {
      if (!$this->nifEspanolValido($nif)) {
        $errores[] = "{$etiqueta}: el NIF del cliente '{$nif}' no tiene un formato válido";
        return null;
      }
      return ['nombre' => $nombre, 'nif' => $nif];
    }
    if (strlen($nif) > 20) {
      $errores[] = "{$etiqueta}: el identificador fiscal del cliente supera los 20 caracteres";
      return null;
    }
    // NIF-IVA (02) si empieza por el prefijo del país; si no, "ID en el país de residencia" (04).
    $idType = str_starts_with($nif, $iso) ? '02' : '04';

    return ['nombre' => $nombre, 'idOtro' => ['pais' => $iso, 'tipo' => $idType, 'id' => $nif]];
  }

  /** Tipo de rectificada y número de serie + factura tal y como se comunica al SII. */
  private function numSerie(string $tipo, int $num, array $empresa): string
  {
    if ($tipo === 'A') {
      $serie = trim((string) ($empresa['SerieAbonos'] ?? ''));
      return ($serie !== '' ? $serie : 'A-') . $num;
    }
    return trim((string) ($empresa['SerieFacturas'] ?? '')) . $num;
  }

  // ------------------------------------------------------------------------------------------
  // XML
  // ------------------------------------------------------------------------------------------

  /** @param array<string, mixed> $titular */
  private function documentoVacio(array $titular): DOMDocument
  {
    $dom = new DOMDocument('1.0', 'UTF-8');
    $dom->formatOutput = false;
    $raiz = $dom->createElementNS(self::NS_LR, 'siiLR:SuministroLRFacturasEmitidas');
    $raiz->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:sii', self::NS_SII);
    $dom->appendChild($raiz);

    $cab = $this->el($dom, $raiz, self::NS_SII, 'sii:Cabecera');
    $this->el($dom, $cab, self::NS_SII, 'sii:IDVersionSii', self::VERSION_SII);
    $tit = $this->el($dom, $cab, self::NS_SII, 'sii:Titular');
    $this->el($dom, $tit, self::NS_SII, 'sii:NombreRazon', $titular['nombre']);
    $this->el($dom, $tit, self::NS_SII, 'sii:NIF', $titular['nif']);
    $this->el($dom, $cab, self::NS_SII, 'sii:TipoComunicacion', 'A0');

    return $dom;
  }

  /**
   * @param array<string, mixed> $titular
   * @param array<string, mixed> $d
   */
  private function documentoUnRegistro(array $titular, array $d): DOMDocument
  {
    $dom = $this->documentoVacio($titular);
    $this->anadirRegistro($dom, $dom->documentElement, $titular, $d);

    return $dom;
  }

  /**
   * @param array<string, mixed> $titular
   * @param array<string, mixed> $d
   */
  private function anadirRegistro(DOMDocument $dom, DOMElement $raiz, array $titular, array $d): void
  {
    $reg = $this->el($dom, $raiz, self::NS_LR, 'siiLR:RegistroLRFacturasEmitidas');

    $per = $this->el($dom, $reg, self::NS_SII, 'sii:PeriodoLiquidacion');
    $this->el($dom, $per, self::NS_SII, 'sii:Ejercicio', (string) $d['ejercicio']);
    $this->el($dom, $per, self::NS_SII, 'sii:Periodo', (string) $d['periodo']);

    $id = $this->el($dom, $reg, self::NS_LR, 'siiLR:IDFactura');
    $emisor = $this->el($dom, $id, self::NS_SII, 'sii:IDEmisorFactura');
    $this->el($dom, $emisor, self::NS_SII, 'sii:NIF', $titular['nif']);
    $this->el($dom, $id, self::NS_SII, 'sii:NumSerieFacturaEmisor', $d['numSerie']);
    $this->el($dom, $id, self::NS_SII, 'sii:FechaExpedicionFacturaEmisor', $d['fecha']);

    $fe = $this->el($dom, $reg, self::NS_LR, 'siiLR:FacturaExpedida');
    $this->el($dom, $fe, self::NS_SII, 'sii:TipoFactura', $d['abono'] ? 'R1' : 'F1');
    if ($d['abono']) {
      $this->el($dom, $fe, self::NS_SII, 'sii:TipoRectificativa', 'I');
      if ($d['rectificada'] !== null) {
        $fr = $this->el($dom, $fe, self::NS_SII, 'sii:FacturasRectificadas');
        $idr = $this->el($dom, $fr, self::NS_SII, 'sii:IDFacturaRectificada');
        $this->el($dom, $idr, self::NS_SII, 'sii:NumSerieFacturaEmisor', $d['rectificada']['numSerie']);
        $this->el($dom, $idr, self::NS_SII, 'sii:FechaExpedicionFacturaEmisor', $d['rectificada']['fecha']);
      }
    }
    $this->el($dom, $fe, self::NS_SII, 'sii:ClaveRegimenEspecialOTrascendencia', '01');
    $this->el($dom, $fe, self::NS_SII, 'sii:ImporteTotal', $this->imp((float) $d['importeTotal']));
    $this->el($dom, $fe, self::NS_SII, 'sii:DescripcionOperacion', $d['descripcion']);

    $cp = $this->el($dom, $fe, self::NS_SII, 'sii:Contraparte');
    $this->el($dom, $cp, self::NS_SII, 'sii:NombreRazon', $d['contraparte']['nombre']);
    if (isset($d['contraparte']['nif'])) {
      $this->el($dom, $cp, self::NS_SII, 'sii:NIF', $d['contraparte']['nif']);
    } else {
      $otro = $this->el($dom, $cp, self::NS_SII, 'sii:IDOtro');
      $this->el($dom, $otro, self::NS_SII, 'sii:CodigoPais', $d['contraparte']['idOtro']['pais']);
      $this->el($dom, $otro, self::NS_SII, 'sii:IDType', $d['contraparte']['idOtro']['tipo']);
      $this->el($dom, $otro, self::NS_SII, 'sii:ID', $d['contraparte']['idOtro']['id']);
    }

    $td = $this->el($dom, $fe, self::NS_SII, 'sii:TipoDesglose');
    $df = $this->el($dom, $td, self::NS_SII, 'sii:DesgloseFactura');
    $sujeta = $this->el($dom, $df, self::NS_SII, 'sii:Sujeta');
    if ($d['exentoBase'] != 0.0) {
      $ex = $this->el($dom, $sujeta, self::NS_SII, 'sii:Exenta');
      $det = $this->el($dom, $ex, self::NS_SII, 'sii:DetalleExenta');
      $this->el($dom, $det, self::NS_SII, 'sii:CausaExencion', $d['causaExencion']);
      $this->el($dom, $det, self::NS_SII, 'sii:BaseImponible', $this->imp((float) $d['exentoBase']));
    }
    if ($d['noExentos'] !== []) {
      $ne = $this->el($dom, $sujeta, self::NS_SII, 'sii:NoExenta');
      $this->el($dom, $ne, self::NS_SII, 'sii:TipoNoExenta', $d['sujetoPasivo'] ? 'S2' : 'S1');
      $dg = $this->el($dom, $ne, self::NS_SII, 'sii:DesgloseIVA');
      foreach ($d['noExentos'] as $t) {
        $di = $this->el($dom, $dg, self::NS_SII, 'sii:DetalleIVA');
        $this->el($dom, $di, self::NS_SII, 'sii:TipoImpositivo', $this->imp((float) $t['pje']));
        $this->el($dom, $di, self::NS_SII, 'sii:BaseImponible', $this->imp((float) $t['base']));
        $this->el($dom, $di, self::NS_SII, 'sii:CuotaRepercutida', $this->imp((float) $t['iva']));
        if ($t['pjeRec'] > 0.0 || $t['rec'] != 0.0) {
          $this->el($dom, $di, self::NS_SII, 'sii:TipoRecargoEquivalencia', $this->imp((float) $t['pjeRec']));
          $this->el($dom, $di, self::NS_SII, 'sii:CuotaRecargoEquivalencia', $this->imp((float) $t['rec']));
        }
      }
    }
  }

  private function el(DOMDocument $dom, DOMElement $padre, string $ns, string $nombre, ?string $valor = null): DOMElement
  {
    $e = $dom->createElementNS($ns, $nombre);
    if ($valor !== null) {
      $e->appendChild($dom->createTextNode($valor));
    }
    $padre->appendChild($e);

    return $e;
  }

  private function imp(float $v): string
  {
    $v = round($v, 2);
    if ($v == 0.0) {
      return '0.00';
    }

    return number_format($v, 2, '.', '');
  }

  // ------------------------------------------------------------------------------------------
  // Validación contra XSD
  // ------------------------------------------------------------------------------------------

  /** @return list<string> mensajes de error (vacío = válido) */
  private function erroresXsd(DOMDocument $dom): array
  {
    if (!is_file($this->rutaXsd)) {
      throw new RuntimeException('Falta el esquema oficial del SII en resources/sii/SuministroLR.xsd');
    }
    $previo = libxml_use_internal_errors(true);
    libxml_clear_errors();
    try {
      $ok = $dom->schemaValidate($this->rutaXsd);
      $msgs = [];
      foreach (libxml_get_errors() as $err) {
        $msgs[] = trim($err->message);
      }
      libxml_clear_errors();
    } finally {
      libxml_use_internal_errors($previo);
    }

    if ($ok && $msgs === []) {
      return [];
    }

    return $msgs !== [] ? $msgs : ['El XML no cumple el esquema'];
  }

  /**
   * Valida los registros contra el XSD y devuelve los válidos; los inválidos pasan a $errores.
   *
   * @param list<array{fila: array<string, mixed>, datos: array<string, mixed>}> $validos
   * @param array<string, mixed> $titular
   * @param array<string, mixed> $ctx
   * @param list<array<string, mixed>> $errores
   * @return list<array{fila: array<string, mixed>, datos: array<string, mixed>}>
   */
  private function validarContraXsd(array $validos, array $titular, array $ctx, array &$errores): array
  {
    $buenos = [];
    foreach (array_chunk($validos, self::MAX_REGISTROS_LOTE) as $trozo) {
      $dom = $this->documentoVacio($titular);
      foreach ($trozo as $v) {
        $this->anadirRegistro($dom, $dom->documentElement, $titular, $v['datos']);
      }
      if ($this->erroresXsd($dom) === []) {
        array_push($buenos, ...$trozo);
        continue;
      }
      foreach ($trozo as $v) {
        $msgs = $this->erroresXsd($this->documentoUnRegistro($titular, $v['datos']));
        if ($msgs === []) {
          $buenos[] = $v;
        } else {
          $errores[] = $this->resumenFactura($v['fila'], $ctx)
            + ['errores' => array_map(static fn (string $m): string => 'XSD: ' . $m, array_slice($msgs, 0, 3))];
        }
      }
    }

    return $buenos;
  }

  // ------------------------------------------------------------------------------------------
  // Acceso a datos
  // ------------------------------------------------------------------------------------------

  /**
   * @param list<string>|null $incluirEstados estados cuyos registros se vuelven a considerar (regenerar)
   * @return list<array<string, mixed>>
   */
  private function facturasPendientes(string $empresa, string $desde, string $hasta, ?array $incluirEstados): array
  {
    $columnas = 'f.Empresa, f.FacturaTipo, f.Factura, f.Cliente, f.Fecha, f.Importe, f.SujetoPasivo, '
      . 'f.ImpRetIrpf, f.FirmaFacturaAnterior';
    for ($i = 1; $i <= 6; $i++) {
      $columnas .= ", f.ImporteBase{$i}, f.PjeIva{$i}, f.ImporteIva{$i}, f.PjeRec{$i}, f.ImporteRec{$i}";
    }
    $exclusion = "NOT EXISTS (SELECT 1 FROM SiiRegistros s
                  WHERE RTRIM(s.Empresa) = RTRIM(f.Empresa) AND RTRIM(s.FacturaTipo) = RTRIM(f.FacturaTipo)
                    AND s.Factura = f.Factura AND RTRIM(s.TipoComunicacion) = 'A0'";
    if ($incluirEstados !== null && $incluirEstados !== []) {
      $lista = implode(', ', array_map(static fn (string $e): string => "'" . $e . "'", $incluirEstados));
      $exclusion .= " AND RTRIM(s.Estado) NOT IN ({$lista})";
    }
    $exclusion .= ')';

    $st = $this->pdo->prepare(
      "SELECT TOP " . (self::MAX_PENDIENTES + 1) . " {$columnas}
       FROM Facturas f
       WHERE RTRIM(f.Empresa) = :e AND RTRIM(f.FacturaTipo) IN ('F', 'A')
         AND f.Fecha >= CONVERT(datetime, :d1, 120) AND f.Fecha < CONVERT(datetime, :d2, 120)
         AND {$exclusion}
       ORDER BY f.Fecha, f.FacturaTipo, f.Factura"
    );
    $st->execute(['e' => $empresa, 'd1' => $desde, 'd2' => $hasta]);
    $filas = $st->fetchAll(PDO::FETCH_ASSOC);
    $st->closeCursor();

    return $filas;
  }

  /**
   * Datos auxiliares de un lote de facturas: empresa, clientes y facturas rectificadas.
   *
   * @param list<array<string, mixed>> $filas
   * @return array{empresa: array<string, mixed>, clientes: array<string, array<string, mixed>>, rectificadas: array<string, string>}
   */
  private function contexto(string $empresa, array $filas): array
  {
    $st = $this->pdo->prepare(
      "SELECT RTRIM(Codigo) AS Codigo, RTRIM(ISNULL(SerieFacturas, '')) AS SerieFacturas,
              RTRIM(ISNULL(SerieAbonos, '')) AS SerieAbonos
       FROM Empresas_Ges WHERE RTRIM(Codigo) = :c"
    );
    $st->execute(['c' => $empresa]);
    $emp = $st->fetch(PDO::FETCH_ASSOC) ?: [];
    $st->closeCursor();

    $codigos = [];
    $origenes = [];
    foreach ($filas as $f) {
      $c = trim((string) ($f['Cliente'] ?? ''));
      if ($c !== '') {
        $codigos[$c] = true;
      }
      if (preg_match('/^RECT:([FA])\/(\d+)$/', trim((string) ($f['FirmaFacturaAnterior'] ?? '')), $m) === 1) {
        $origenes[$m[1] . '|' . $m[2]] = [$m[1], (int) $m[2]];
      }
    }

    $clientes = [];
    foreach (array_chunk(array_keys($codigos), 400) as $trozo) {
      $ph = implode(', ', array_fill(0, count($trozo), '?'));
      $st = $this->pdo->prepare(
        "SELECT RTRIM(Codigo) AS Codigo, RTRIM(ISNULL(RazonSocial, '')) AS RazonSocial,
                RTRIM(ISNULL(NIF, '')) AS NIF, RTRIM(ISNULL(Pais, '')) AS Pais,
                RTRIM(ISNULL(CodigoPaisCliente, '')) AS CodigoPaisCliente
         FROM Clientes WHERE RTRIM(Codigo) IN ({$ph})"
      );
      $st->execute(array_map('strval', $trozo));
      while (($r = $st->fetch(PDO::FETCH_ASSOC)) !== false) {
        $clientes[(string) $r['Codigo']] = $r;
      }
      $st->closeCursor();
    }

    $rectificadas = [];
    foreach ($origenes as $clave => [$tipo, $num]) {
      $st = $this->pdo->prepare(
        'SELECT Fecha FROM Facturas WHERE RTRIM(Empresa) = :e AND RTRIM(FacturaTipo) = :t AND Factura = :n'
      );
      $st->execute(['e' => $empresa, 't' => $tipo, 'n' => $num]);
      $fecha = $st->fetchColumn();
      $st->closeCursor();
      if ($fecha !== false && $fecha !== null) {
        $rectificadas[$clave] = (string) $fecha;
      }
    }

    return ['empresa' => $emp, 'clientes' => $clientes, 'rectificadas' => $rectificadas];
  }

  /**
   * Solo las tiendas que declaran el SII (interruptor «Declara SII» de su ficha, Empresas_Ges.DeclaraSii)
   * pueden preparar o consultar el XML. NULL o 0 = no declara.
   */
  private function exigirDeclaraSii(string $empresa): void
  {
    $st = $this->pdo->prepare('SELECT DeclaraSii FROM Empresas_Ges WHERE RTRIM(Codigo) = :c');
    $st->execute(['c' => $empresa]);
    $valor = $st->fetchColumn();
    $st->closeCursor();
    if ((int) $valor !== 1) {
      throw new RuntimeException(
        "La tienda {$empresa} no declara SII. Active «Declara SII» en su ficha para usar este módulo.",
        409
      );
    }
  }

  /**
   * Titular de los libros (la empresa) y problemas de datos que impiden generar.
   *
   * @return array{nif: string, nombre: string, errores: list<string>}
   */
  private function titular(string $empresa): array
  {
    $st = $this->pdo->prepare(
      "SELECT RTRIM(ISNULL(NIF, '')) AS NIF, RTRIM(ISNULL(NombreFiscal, '')) AS NombreFiscal,
              RTRIM(ISNULL(Nombre, '')) AS Nombre
       FROM Empresas_Ges WHERE RTRIM(Codigo) = :c"
    );
    $st->execute(['c' => $empresa]);
    $r = $st->fetch(PDO::FETCH_ASSOC);
    $st->closeCursor();
    if ($r === false) {
      throw new InvalidArgumentException("La empresa {$empresa} no existe");
    }

    $errores = [];
    $nif = $this->normalizarNif((string) $r['NIF']);
    if ($nif === '') {
      $errores[] = "La empresa {$empresa} no tiene NIF: complételo en la ficha de la tienda.";
    } elseif (!$this->nifEspanolValido($nif)) {
      $errores[] = "El NIF de la empresa {$empresa} ('{$nif}') no tiene un formato válido para el SII.";
    }
    $nombre = trim((string) $r['NombreFiscal']) !== '' ? trim((string) $r['NombreFiscal']) : trim((string) $r['Nombre']);
    if ($nombre === '') {
      $errores[] = "La empresa {$empresa} no tiene nombre fiscal.";
    }

    return ['nif' => $nif, 'nombre' => mb_substr($nombre, 0, 120), 'errores' => $errores];
  }

  private function estadoRegistro(string $empresa, string $tipo, int $num): ?string
  {
    $st = $this->pdo->prepare(
      "SELECT RTRIM(Estado) FROM SiiRegistros
       WHERE RTRIM(Empresa) = :e AND RTRIM(FacturaTipo) = :t AND Factura = :n AND RTRIM(TipoComunicacion) = 'A0'"
    );
    $st->execute(['e' => $empresa, 't' => $tipo, 'n' => $num]);
    $v = $st->fetchColumn();
    $st->closeCursor();

    return $v === false ? null : (string) $v;
  }

  /**
   * @param array<string, mixed> $d
   * @param array<string, mixed> $titular
   */
  private function insertarRegistro(string $empresa, string $tipo, int $num, array $d, array $titular, string $xml, string $huella, string $usuario, string $ahora): void
  {
    $st = $this->pdo->prepare(
      "INSERT INTO SiiRegistros
        (Empresa, FacturaTipo, Factura, TipoComunicacion, Estado, Ejercicio, Periodo, NumSerieFactura, FechaFactura,
         NifEmisor, NifContraparte, ImporteTotal, Xml, Huella, Usuario, FechaGeneracion, FechaAlta)
       VALUES
        (:e, :t, :n, 'A0', 'generado', :y, :p, :ns, CONVERT(datetime, :ff, 120),
         :nife, :nifc, :imp, :xml, :h, :u, CONVERT(datetime, :fg, 120), CONVERT(datetime, :fa, 120))"
    );
    $st->execute($this->paramsRegistro($empresa, $tipo, $num, $d, $titular, $xml, $huella, $usuario, $ahora) + ['fa' => $ahora]);
  }

  /**
   * @param array<string, mixed> $d
   * @param array<string, mixed> $titular
   */
  private function actualizarRegistro(string $empresa, string $tipo, int $num, array $d, array $titular, string $xml, string $huella, string $usuario, string $ahora): void
  {
    $st = $this->pdo->prepare(
      "UPDATE SiiRegistros
       SET Estado = 'generado', Ejercicio = :y, Periodo = :p, NumSerieFactura = :ns,
           FechaFactura = CONVERT(datetime, :ff, 120), NifEmisor = :nife, NifContraparte = :nifc,
           ImporteTotal = :imp, Xml = :xml, Huella = :h, Usuario = :u, FechaGeneracion = CONVERT(datetime, :fg, 120)
       WHERE RTRIM(Empresa) = :e AND RTRIM(FacturaTipo) = :t AND Factura = :n AND RTRIM(TipoComunicacion) = 'A0'
         AND RTRIM(Estado) IN ('pendiente', 'generado')"
    );
    $st->execute($this->paramsRegistro($empresa, $tipo, $num, $d, $titular, $xml, $huella, $usuario, $ahora));
  }

  /**
   * @param array<string, mixed> $d
   * @param array<string, mixed> $titular
   * @return array<string, mixed>
   */
  private function paramsRegistro(string $empresa, string $tipo, int $num, array $d, array $titular, string $xml, string $huella, string $usuario, string $ahora): array
  {
    $nifc = $d['contraparte']['nif'] ?? ($d['contraparte']['idOtro']['id'] ?? '');

    return [
      'e' => $empresa,
      't' => $tipo,
      'n' => $num,
      'y' => (int) $d['ejercicio'],
      'p' => (string) $d['periodo'],
      'ns' => (string) $d['numSerie'],
      'ff' => (string) $d['fechaSql'],
      'nife' => $titular['nif'],
      'nifc' => $nifc,
      'imp' => (float) $d['importeTotal'],
      'xml' => $xml,
      'h' => $huella,
      'u' => $usuario,
      'fg' => $ahora,
    ];
  }

  // ------------------------------------------------------------------------------------------
  // Utilidades
  // ------------------------------------------------------------------------------------------

  /**
   * @param array<string, mixed> $q
   * @return array{0: string, 1: int, 2: string}
   */
  private function parametrosPeriodo(array $q): array
  {
    $empresa = trim((string) ($q['empresa'] ?? ''));
    if ($empresa === '') {
      throw new InvalidArgumentException('La empresa es obligatoria: el SII se genera siempre para una sola empresa');
    }
    if ($this->empresas->obtener($empresa) === null) {
      throw new InvalidArgumentException("La empresa {$empresa} no existe");
    }
    $this->exigirDeclaraSii($empresa);
    $ejercicio = (int) ($q['ejercicio'] ?? 0);
    if ($ejercicio < 2000 || $ejercicio > 2100) {
      throw new InvalidArgumentException('Indique un ejercicio válido (año)');
    }
    $periodo = trim((string) ($q['periodo'] ?? ''));
    if ($periodo !== '') {
      if (!preg_match('/^\d{1,2}$/', $periodo) || (int) $periodo < 1 || (int) $periodo > 12) {
        throw new InvalidArgumentException('El periodo debe ser un mes entre 01 y 12');
      }
      $periodo = str_pad((string) (int) $periodo, 2, '0', STR_PAD_LEFT);
    }

    return [$this->empresas->obtener($empresa)['codigo'], $ejercicio, $periodo];
  }

  /** @return array{0: string, 1: string} desde (incluido) y hasta (excluido) como 'Y-m-d H:i:s' */
  private function rangoFechas(int $ejercicio, string $periodo): array
  {
    if ($periodo === '') {
      return [sprintf('%04d-01-01 00:00:00', $ejercicio), sprintf('%04d-01-01 00:00:00', $ejercicio + 1)];
    }
    $mes = (int) $periodo;
    $sig = $mes === 12 ? sprintf('%04d-01-01 00:00:00', $ejercicio + 1) : sprintf('%04d-%02d-01 00:00:00', $ejercicio, $mes + 1);

    return [sprintf('%04d-%02d-01 00:00:00', $ejercicio, $mes), $sig];
  }

  /** @return array{sii: string, sql: string, anio: int, mes: string}|null */
  private function fechaDe(mixed $valor): ?array
  {
    if ($valor === null || $valor === '') {
      return null;
    }
    $ts = strtotime((string) $valor);
    if ($ts === false) {
      return null;
    }

    return [
      'sii' => date('d-m-Y', $ts),
      'sql' => date('Y-m-d H:i:s', $ts),
      'anio' => (int) date('Y', $ts),
      'mes' => date('m', $ts),
    ];
  }

  private function normalizarNif(string $nif): string
  {
    $nif = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $nif) ?? '');
    // Prefijo ES delante de un NIF español (ES + 9 caracteres).
    if (strlen($nif) === 11 && str_starts_with($nif, 'ES')) {
      $nif = substr($nif, 2);
    }

    return $nif;
  }

  /** Formato admitido por el esquema del SII (NIFType). */
  private function nifEspanolValido(string $nif): bool
  {
    return preg_match('/^([A-Z]\d{7}[A-Z]|\d{8}[A-Z]|[A-Z]\d{8})$/', $nif) === 1;
  }

  /** ISO 3166-1 alpha-2 del país del cliente, o null si no se reconoce. */
  private function codigoPais(array $cli): ?string
  {
    foreach ([(string) ($cli['CodigoPaisCliente'] ?? ''), (string) ($cli['Pais'] ?? '')] as $v) {
      $v = strtoupper(trim($v));
      if (preg_match('/^[A-Z]{2}$/', $v) === 1) {
        return $v;
      }
    }
    $nombre = $this->normalizarNombre((string) ($cli['Pais'] ?? ''));
    if ($nombre === '') {
      return 'ES';
    }
    $mapa = $this->mapaPaises();
    if (isset($mapa[$nombre])) {
      return $mapa[$nombre];
    }

    return self::NOMBRES_PAIS[$nombre] ?? null;
  }

  /** @return array<string, string> */
  private function mapaPaises(): array
  {
    if ($this->mapaPaises !== null) {
      return $this->mapaPaises;
    }
    $this->mapaPaises = [];
    try {
      $st = $this->pdo->query('SELECT RTRIM(Codigo) AS c, RTRIM(Nombre) AS n FROM Paises');
      while ($st !== false && ($r = $st->fetch(PDO::FETCH_ASSOC)) !== false) {
        $c = strtoupper(trim((string) $r['c']));
        if (preg_match('/^[A-Z]{2}$/', $c) === 1) {
          $this->mapaPaises[$this->normalizarNombre((string) $r['n'])] = $c;
        }
      }
    } catch (\Throwable) {
      // Sin tabla de países se usa solo la lista interna.
    }

    return $this->mapaPaises;
  }

  private function normalizarNombre(string $s): string
  {
    $s = trim($s);
    if ($s === '') {
      return '';
    }
    $t = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s);
    if ($t !== false && $t !== '') {
      $s = $t;
    }
    $s = strtoupper(preg_replace('/[^A-Za-z ]/', '', $s) ?? '');

    return trim(preg_replace('/\s+/', ' ', $s) ?? '');
  }

  /**
   * @param array<string, mixed> $f
   * @param array<string, mixed> $ctx
   * @return array<string, mixed>
   */
  private function resumenFactura(array $f, array $ctx): array
  {
    $tipo = strtoupper(trim((string) $f['FacturaTipo']));
    $cod = trim((string) ($f['Cliente'] ?? ''));
    $cli = $ctx['clientes'][$cod] ?? null;
    $fecha = $this->fechaDe($f['Fecha'] ?? null);

    return [
      'facturaTipo' => $tipo,
      'factura' => (int) $f['Factura'],
      'numSerie' => $this->numSerie($tipo, (int) $f['Factura'], $ctx['empresa']),
      'fecha' => $fecha !== null ? date('Y-m-d', strtotime($fecha['sql'])) : null,
      'cliente' => $cod,
      'clienteNombre' => $cli !== null ? (string) $cli['RazonSocial'] : '',
      'importe' => round((float) ($f['Importe'] ?? 0), 2),
    ];
  }
}
