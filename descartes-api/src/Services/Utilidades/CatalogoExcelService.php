<?php

declare(strict_types=1);

namespace Descartes\Api\Services\Utilidades;

use Descartes\Api\Config\EntityConfig;
use Descartes\Api\Services\MantenimientoService;
use PDO;

/**
 * Exportación / importación del catálogo (macrofamilias, familias, subfamilias y artículos)
 * en un único libro de Excel con una hoja por tabla.
 *
 * La hoja de artículos lleva TODAS las columnas de la tabla Articulos (con su nombre de columna como
 * cabecera), más el código y la descripción de la macrofamilia, familia y subfamilia a modo informativo.
 * Las columnas informativas (cabecera gris) se exportan pero se ignoran al importar: calculadas
 * (stock, último precio, fechas de última compra/venta…) o descriptivas.
 *
 * Importación: se procesa en una transacción y por orden (macrofamilias → familias → subfamilias →
 * artículos) para que una familia nueva pueda usarse en el mismo fichero. Si hay algún error no se
 * guarda nada; «simular» deja el mismo informe sin guardar.
 * Una celda vacía no cambia el dato existente (para vaciar un campo hay que hacerlo en la ficha).
 */
final class CatalogoExcelService
{
  /** Orden de proceso y hojas del libro. */
  private const HOJAS = [
    'macrofamilias' => 'Macrofamilias',
    'familias' => 'Familias',
    'subfamilias' => 'Subfamilias',
    'articulos' => 'Artículos',
  ];

  /** Máximo de errores detallados por hoja en el informe. */
  private const MAX_ERRORES_DETALLE = 100;

  /** Límite de caracteres de una celda de Excel. */
  private const MAX_CELDA = 32000;

  /** Columnas de Articulos que se exportan pero no se importan (calculadas o de sistema). */
  private const ARTICULOS_INFORMATIVAS = [
    'LUpdate', 'NumEtiElectronica', 'CentralStock', 'CentralPdteRecibir', 'CentralStockReservado',
    'CentralPdteEntrega', 'CentralUltFechaPrevision', 'PendienteRecibir', 'PendienteEntrega',
    'FechaUltimaVenta', 'FechaUltComp', 'FechaBaja', 'PrecioMedio', 'PrecioMedioCalculado',
    'PrecioMedioST', 'PrecioUltimo', 'PrecioUltimoST', 'PrecioBaseUltimo',
  ];

  private PDO $pdo;
  private MantenimientoService $mantenimiento;

  /** @var list<array<string, mixed>>|null */
  private ?array $columnasArticulos = null;

  public function __construct(PDO $pdo, MantenimientoService $mantenimiento)
  {
    $this->pdo = $pdo;
    $this->mantenimiento = $mantenimiento;
  }

  /* ------------------------------------------------------------------ columnas */

  /**
   * Columnas de una hoja.
   * k: clave (campo de la API o columna SQL); h: cabecera; t: texto | num | int | bool | fecha;
   * src: clave en la fila exportada; dest: api (pasa por el servicio de mantenimiento) | raw (UPDATE directo).
   *
   * @return list<array<string, mixed>>
   */
  private function columnas(string $entidad): array
  {
    $c = static fn (string $k, string $h, string $t = 'texto', float $w = 16, bool $info = false): array => [
      'k' => $k, 'h' => $h, 't' => $t, 'w' => $w, 'info' => $info, 'src' => $k, 'dest' => 'api',
    ];

    switch ($entidad) {
      case 'macrofamilias':
        return [$c('codigo', 'Código', 'texto', 12), $c('descripcion', 'Descripción', 'texto', 40)];
      case 'familias':
        return [
          $c('codigo', 'Código', 'texto', 12),
          $c('descripcion', 'Descripción', 'texto', 40),
          $c('macroFamiliaCodigo', 'Código macrofamilia', 'texto', 22),
          $c('macroDescripcion', 'Macrofamilia', 'texto', 34, true),
          $c('cuentaCtb', 'CuentaCtb', 'num', 14),
          $c('cuentaCtbIta', 'CuentaCtbIta', 'texto', 14),
          $c('idWeb', 'idWeb', 'int', 10),
          $c('ctaTraspasoEntrada', 'CtaTraspasoEntrada', 'num', 20),
          $c('ctaTraspasoSalida', 'CtaTraspasoSalida', 'num', 20),
        ];
      case 'subfamilias':
        return [
          $c('codigo', 'Código', 'texto', 12),
          $c('descripcion', 'Descripción', 'texto', 40),
          $c('familiaCodigo', 'Código familia', 'texto', 18),
          $c('familiaDescripcion', 'Familia', 'texto', 34, true),
          $c('cuentaCtb', 'CuentaCtb', 'num', 14),
          $c('idWeb', 'idWeb', 'int', 10),
          $c('idWeb2', 'idWeb2', 'int', 10),
          $c('idWeb3', 'idWeb3', 'int', 10),
          $c('idWeb4', 'idWeb4', 'int', 10),
          $c('ctaTraspasoEntrada', 'CtaTraspasoEntrada', 'num', 20),
          $c('ctaTraspasoSalida', 'CtaTraspasoSalida', 'num', 20),
        ];
      case 'articulos':
        return $this->columnasArticulos();
    }

    return [];
  }

  /**
   * Todas las columnas de Articulos, leídas del esquema real, con el desglose de familias a continuación
   * del código. Las que la ficha conoce pasan por el servicio de mantenimiento (validaciones); el resto
   * se escribe directamente.
   *
   * @return list<array<string, mixed>>
   */
  private function columnasArticulos(): array
  {
    if ($this->columnasArticulos !== null) {
      return $this->columnasArticulos;
    }

    $config = EntityConfig::get('articulos') ?? [];
    $campos = (array) ($config['fields'] ?? []);
    $booleanos = (array) ($config['booleanFields'] ?? []);
    $ocultos = (array) ($config['hidden'] ?? []);
    $inversa = [];
    foreach ($campos as $api => $sql) {
      if (in_array($api, ['precioVenta', 'activo', 'fechaBaja'], true) || in_array($api, $ocultos, true)) {
        continue;
      }
      $inversa[strtolower((string) $sql)] ??= (string) $api;
    }

    $st = $this->pdo->query(
      "SELECT COLUMN_NAME AS nombre, DATA_TYPE AS tipo, COLUMN_TYPE AS completo
       FROM information_schema.COLUMNS
       WHERE TABLE_SCHEMA = DATABASE() AND LOWER(TABLE_NAME) = 'articulos'
       ORDER BY ORDINAL_POSITION"
    );
    $tabla = [];
    while ($st && ($r = $st->fetch(PDO::FETCH_ASSOC))) {
      $tabla[(string) $r['nombre']] = $r;
    }

    $informativas = array_map('strtolower', self::ARTICULOS_INFORMATIVAS);
    $columna = function (string $nombre) use ($tabla, $inversa, $booleanos, $informativas): ?array {
      $r = $tabla[$nombre] ?? null;
      if ($r === null) {
        return null;
      }
      $tipo = strtolower((string) $r['tipo']);
      if (in_array($tipo, ['binary', 'varbinary', 'blob', 'tinyblob', 'mediumblob', 'longblob'], true)) {
        return null;
      }
      $api = $inversa[strtolower($nombre)] ?? null;
      $completo = strtolower((string) $r['completo']);
      if (($api !== null && in_array($api, $booleanos, true)) || str_starts_with($completo, 'tinyint(1)') || $tipo === 'bit') {
        $t = 'bool';
      } elseif (in_array($tipo, ['tinyint', 'smallint', 'mediumint', 'int', 'integer', 'bigint'], true)) {
        $t = 'int';
      } elseif (in_array($tipo, ['float', 'double', 'decimal', 'real'], true)) {
        $t = 'num';
      } elseif (in_array($tipo, ['datetime', 'date', 'timestamp'], true)) {
        $t = 'fecha';
      } else {
        $t = 'texto';
      }
      $ancho = match ($t) {
        'texto' => in_array($tipo, ['text', 'longtext', 'mediumtext'], true) ? 40.0 : 20.0,
        'fecha' => 20.0,
        default => max(10.0, min(18.0, strlen($nombre) + 3.0)),
      };

      return [
        'k' => $api ?? $nombre,
        'h' => $nombre,
        't' => $t,
        'w' => $ancho,
        'info' => in_array(strtolower($nombre), $informativas, true),
        'src' => $nombre,
        'dest' => $api !== null ? 'api' : 'raw',
      ];
    };
    $info = static fn (string $k, string $h, float $w = 28): array => [
      'k' => $k, 'h' => $h, 't' => 'texto', 'w' => $w, 'info' => true, 'src' => $k, 'dest' => 'api',
    ];

    $cols = [];
    $puestas = [];
    $poner = function (string $nombre) use (&$cols, &$puestas, $columna): void {
      $c = $columna($nombre);
      if ($c !== null) {
        $cols[] = $c;
        $puestas[$nombre] = true;
      }
    };

    // Primero los campos obligatorios de la ficha, en su orden; luego los informativos y el resto.
    foreach (['Codigo', 'Descripcion', 'Familia', 'Subfamilia', 'Agrupacion', 'UltProveedor', 'Impuesto'] as $obligatorio) {
      $poner($obligatorio);
    }
    $cols[] = $info('__macroCodigo', 'Macrofamilia (código)', 22);
    $cols[] = $info('__macroDescripcion', 'Macrofamilia (descripción)', 30);
    $cols[] = $info('__familiaDescripcion', 'Familia (descripción)', 30);
    $cols[] = $info('__subfamiliaDescripcion', 'Subfamilia (descripción)', 30);
    foreach (array_keys($tabla) as $nombre) {
      if (!isset($puestas[$nombre])) {
        $poner($nombre);
      }
    }
    $cols[] = ['k' => 'activo', 'h' => 'Activo (SI/NO)', 't' => 'bool', 'w' => 14.0, 'info' => false, 'src' => '__activo', 'dest' => 'api'];

    return $this->columnasArticulos = $cols;
  }

  /* ------------------------------------------------------------------ exportación */

  /**
   * Escribe el libro en $ruta.
   *
   * @return array<string, int> Filas exportadas por hoja.
   */
  public function exportar(string $ruta): array
  {
    $filas = [
      'macrofamilias' => $this->filasMacrofamilias(),
      'familias' => $this->filasFamilias(),
      'subfamilias' => $this->filasSubfamilias(),
      'articulos' => $this->filasArticulos(),
    ];

    $xlsx = new XlsxWriter();
    $cuenta = [];
    foreach (self::HOJAS as $entidad => $nombre) {
      $cols = $this->columnas($entidad);
      $informativas = [];
      foreach ($cols as $i => $c) {
        if (!empty($c['info'])) {
          $informativas[] = $i;
        }
      }
      $datos = [];
      foreach ($filas[$entidad] as $r) {
        $datos[] = array_map(fn (array $c) => $this->valorExportado($r[$c['src']] ?? null, $c['t']), $cols);
      }
      $xlsx->anadirHoja(
        $nombre,
        array_map(static fn (array $c): string => (string) $c['h'], $cols),
        $datos,
        array_map(static fn (array $c): float => (float) $c['w'], $cols),
        $informativas
      );
      $cuenta[$entidad] = count($datos);
    }
    $xlsx->guardar($ruta);

    return $cuenta;
  }

  /** @return string|int|float|bool|null */
  private function valorExportado(mixed $v, string $tipo): mixed
  {
    if ($v === null || $v === '') {
      return null;
    }
    switch ($tipo) {
      case 'bool':
        return is_bool($v) ? $v : ((int) $v) !== 0;
      case 'int':
        return (int) $v;
      case 'num':
        return (float) $v;
      case 'fecha':
        $s = (string) $v;
        if (str_starts_with($s, '0000-00-00')) {
          return null;
        }

        return str_ends_with($s, ' 00:00:00') ? substr($s, 0, 10) : $s;
    }
    $s = (string) $v;

    return mb_strlen($s) > self::MAX_CELDA ? mb_substr($s, 0, self::MAX_CELDA) : $s;
  }

  /** @return list<array<string, mixed>> */
  private function filasMacrofamilias(): array
  {
    return $this->consulta(
      'SELECT RTRIM([Codigo]) AS codigo, RTRIM([Descripcion]) AS descripcion FROM [MacroFamilias] ORDER BY [Codigo]'
    );
  }

  /** @return list<array<string, mixed>> */
  private function filasFamilias(): array
  {
    return $this->consulta(
      'SELECT RTRIM(f.[Codigo]) AS codigo, RTRIM(f.[Descripcion]) AS descripcion,
              RTRIM(f.[MacroFamilia]) AS macroFamiliaCodigo, RTRIM(m.[Descripcion]) AS macroDescripcion,
              f.[CuentaCtb] AS cuentaCtb, RTRIM(f.[CuentaCtbIta]) AS cuentaCtbIta, f.[idWeb] AS idWeb,
              f.[CtaTraspasoEntrada] AS ctaTraspasoEntrada, f.[CtaTraspasoSalida] AS ctaTraspasoSalida
       FROM [Familias] f
       LEFT JOIN [MacroFamilias] m ON RTRIM(m.[Codigo]) = RTRIM(f.[MacroFamilia])
       ORDER BY f.[Codigo]'
    );
  }

  /** @return list<array<string, mixed>> */
  private function filasSubfamilias(): array
  {
    return $this->consulta(
      'SELECT RTRIM(s.[Subfamilia]) AS codigo, RTRIM(s.[Descripción]) AS descripcion,
              RTRIM(s.[Familia]) AS familiaCodigo, RTRIM(f.[Descripcion]) AS familiaDescripcion,
              s.[CuentaCtb] AS cuentaCtb, s.[idWeb] AS idWeb, s.[idWeb2] AS idWeb2, s.[idWeb3] AS idWeb3,
              s.[idWeb4] AS idWeb4, s.[CtaTraspasoEntrada] AS ctaTraspasoEntrada, s.[CtaTraspasoSalida] AS ctaTraspasoSalida
       FROM [Subfamilias] s
       LEFT JOIN [Familias] f ON RTRIM(f.[Codigo]) = RTRIM(s.[Familia])
       ORDER BY s.[Subfamilia]'
    );
  }

  /** @return list<array<string, mixed>> */
  private function filasArticulos(): array
  {
    $filas = $this->consulta(
      'SELECT a.*, RTRIM(f.[MacroFamilia]) AS __macroCodigo, RTRIM(m.[Descripcion]) AS __macroDescripcion,
              RTRIM(f.[Descripcion]) AS __familiaDescripcion, RTRIM(s.[Descripción]) AS __subfamiliaDescripcion,
              CASE WHEN a.[FechaBaja] IS NULL THEN 1 ELSE 0 END AS __activo
       FROM [Articulos] a
       LEFT JOIN [Familias] f ON RTRIM(f.[Codigo]) = RTRIM(a.[Familia])
       LEFT JOIN [MacroFamilias] m ON RTRIM(m.[Codigo]) = RTRIM(f.[MacroFamilia])
       LEFT JOIN [Subfamilias] s ON RTRIM(s.[Subfamilia]) = RTRIM(a.[Subfamilia])
       ORDER BY a.[Codigo]'
    );
    // Las columnas de texto de ancho fijo (char) llegan rellenas de espacios.
    return $filas;
  }

  /** @return list<array<string, mixed>> */
  private function consulta(string $sql): array
  {
    $st = $this->pdo->query($sql);
    if ($st === false) {
      return [];
    }
    $out = [];
    while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
      foreach ($r as $k => $v) {
        if (is_string($v)) {
          $r[$k] = rtrim($v);
        }
      }
      $out[] = $r;
    }

    return $out;
  }

  /* ------------------------------------------------------------------ importación */

  /**
   * @param callable(string, string): bool $puede Permiso del usuario (módulo, acción).
   * @return array<string, mixed>
   */
  public function importar(string $ruta, bool $simular, callable $puede): array
  {
    $libro = (new XlsxReader())->leer($ruta);
    $porNombre = [];
    foreach ($libro as $nombre => $filas) {
      $porNombre[self::normalizar($nombre)] = $filas;
    }
    $reconocidas = 0;
    foreach (self::HOJAS as $nombre) {
      if (isset($porNombre[self::normalizar($nombre)])) {
        $reconocidas++;
      }
    }
    if ($reconocidas === 0) {
      throw new \InvalidArgumentException(
        'El libro no tiene ninguna hoja reconocida. Use las hojas: ' . implode(', ', self::HOJAS)
      );
    }

    // Prepara el esquema de artículos (puede alterar tablas) antes de abrir la transacción.
    try {
      $this->mantenimiento->update('articulos', '__sin_articulo__', []);
    } catch (\Throwable $e) {
      // Solo era la preparación del esquema.
    }

    $hojas = [];
    $errores = 0;
    $aplicar = false;
    $this->pdo->beginTransaction();
    try {
      foreach (self::HOJAS as $entidad => $nombre) {
        $filas = $porNombre[self::normalizar($nombre)] ?? null;
        if ($filas === null) {
          $hojas[] = ['entidad' => $entidad, 'hoja' => $nombre, 'presente' => false, 'filas' => 0, 'creados' => 0, 'actualizados' => 0, 'errores' => 0, 'detalle' => []];
          continue;
        }
        $res = $this->importarHoja($entidad, $nombre, $filas, $puede);
        $errores += $res['errores'];
        $hojas[] = $res;
      }

      $aplicar = !$simular && $errores === 0;
      if ($aplicar) {
        $this->pdo->commit();
      } elseif ($this->pdo->inTransaction()) {
        $this->pdo->rollBack();
      }
    } catch (\Throwable $e) {
      if ($this->pdo->inTransaction()) {
        $this->pdo->rollBack();
      }
      throw $e;
    }

    return [
      'simulado' => $simular,
      'aplicado' => $aplicar,
      'errores' => $errores,
      'hojas' => $hojas,
    ];
  }

  /**
   * @param list<array<int, string>> $filas
   * @param callable(string, string): bool $puede
   * @return array<string, mixed>
   */
  private function importarHoja(string $entidad, string $nombre, array $filas, callable $puede): array
  {
    $res = ['entidad' => $entidad, 'hoja' => $nombre, 'presente' => true, 'filas' => 0, 'creados' => 0, 'actualizados' => 0, 'errores' => 0, 'detalle' => []];
    $error = function (?int $fila, string $codigo, string $mensaje) use (&$res): void {
      $res['errores']++;
      if (count($res['detalle']) < self::MAX_ERRORES_DETALLE) {
        $res['detalle'][] = ['fila' => $fila, 'codigo' => $codigo, 'mensaje' => $mensaje];
      }
    };

    if ($filas === []) {
      return $res;
    }

    // La primera fila con datos son las cabeceras.
    $cabecera = array_shift($filas);
    $indice = [];
    foreach ($cabecera as $c => $texto) {
      if ($c >= 0) {
        $indice[self::normalizar($texto)] = $c;
      }
    }
    $posiciones = [];
    foreach ($this->columnas($entidad) as $col) {
      if (!empty($col['info'])) {
        continue;
      }
      $p = $indice[self::normalizar((string) $col['h'])] ?? null;
      if ($p !== null) {
        $posiciones[] = ['pos' => $p, 'col' => $col];
      }
    }
    $posCodigo = null;
    foreach ($posiciones as $p) {
      if ($p['col']['k'] === 'codigo') {
        $posCodigo = $p['pos'];
      }
    }
    if ($posCodigo === null) {
      $error(null, '', 'Falta la columna «Código» en la primera fila de la hoja');
      return $res;
    }

    $vistos = [];
    foreach ($filas as $fila) {
      $res['filas']++;
      $nroFila = (int) ($fila[-1] ?? 0);
      $codigo = trim($fila[$posCodigo] ?? '');
      if ($codigo === '') {
        $error($nroFila, '', 'Falta el código');
        continue;
      }
      $clave = mb_strtolower($codigo);
      if (isset($vistos[$clave])) {
        $error($nroFila, $codigo, 'Código repetido en la hoja (ya aparece en la fila ' . $vistos[$clave] . ')');
        continue;
      }
      $vistos[$clave] = $nroFila;

      $data = ['codigo' => $codigo];
      $raw = [];
      $mensajeConversion = null;
      foreach ($posiciones as $p) {
        $col = $p['col'];
        if ($col['k'] === 'codigo') {
          continue;
        }
        $valor = trim($fila[$p['pos']] ?? '');
        if ($valor === '') {
          continue;
        }
        $convertido = self::convertir($valor, $col);
        if ($convertido instanceof \Closure) {
          $mensajeConversion = $convertido();
          break;
        }
        if ($col['dest'] === 'raw') {
          $raw[(string) $col['k']] = is_bool($convertido) ? (int) $convertido : $convertido;
        } else {
          $data[(string) $col['k']] = $convertido;
        }
      }
      if ($mensajeConversion !== null) {
        $error($nroFila, $codigo, $mensajeConversion);
        continue;
      }

      try {
        $existe = $this->existeRegistro($entidad, $codigo);
        if (!$puede($entidad, $existe ? 'editar' : 'crear')) {
          $error($nroFila, $codigo, 'No tiene permiso para ' . ($existe ? 'modificar' : 'crear') . ' en «' . $nombre . '»');
          continue;
        }
        if ($entidad === 'articulos' && $existe && array_key_exists('activo', $data)) {
          // Solo se cambia el estado si realmente cambia (evita comprobar dependencias de lo que ya está de baja).
          if ($data['activo'] === $this->articuloActivo($codigo)) {
            unset($data['activo']);
          }
        }
        $problema = $this->comprobarReferencias($entidad, $codigo, $data, $existe);
        if ($problema !== null) {
          $error($nroFila, $codigo, $problema);
          continue;
        }

        if ($existe) {
          $cambios = $data;
          unset($cambios['codigo']);
          if ($cambios !== []) {
            $this->mantenimiento->update($entidad, $codigo, $cambios, 'EXCEL');
          }
          $res['actualizados']++;
        } else {
          $this->mantenimiento->create($entidad, $data, ['importacion' => true]);
          $res['creados']++;
        }
        if ($raw !== []) {
          $this->actualizarColumnas($codigo, $raw);
        }
      } catch (\PDOException $e) {
        $error($nroFila, $codigo, 'Error de base de datos: ' . self::mensajeBd($e));
      } catch (\Throwable $e) {
        $error($nroFila, $codigo, $e->getMessage());
      }
    }

    return $res;
  }

  /** Quita el prefijo «SQLSTATE[..]: ..: 1406» del mensaje de PDO para que se lea. */
  private static function mensajeBd(\PDOException $e): string
  {
    $m = $e->getMessage();
    $pos = strrpos($m, ': ');

    return mb_substr($pos !== false ? substr($m, $pos + 2) : $m, 0, 200);
  }

  /** @param array<string, mixed> $raw Columna SQL => valor (solo columnas leídas del esquema). */
  private function actualizarColumnas(string $codigo, array $raw): void
  {
    $sets = [];
    $params = ['cod' => $codigo];
    $i = 0;
    foreach ($raw as $col => $valor) {
      $p = 'r' . $i++;
      $sets[] = "[{$col}] = :{$p}";
      $params[$p] = $valor;
    }
    $st = $this->pdo->prepare('UPDATE [Articulos] SET ' . implode(', ', $sets) . ' WHERE RTRIM([Codigo]) = :cod');
    $st->execute($params);
  }

  private function articuloActivo(string $codigo): bool
  {
    $st = $this->pdo->prepare('SELECT CASE WHEN [FechaBaja] IS NULL THEN 1 ELSE 0 END FROM [Articulos] WHERE RTRIM([Codigo]) = :c');
    $st->execute(['c' => $codigo]);

    return (int) $st->fetchColumn() === 1;
  }

  /**
   * Convierte el texto de la celda al tipo de la columna. Si no es válido devuelve un \Closure que
   * devuelve el mensaje de error.
   *
   * @param array<string, mixed> $col
   * @return string|int|float|bool|\Closure
   */
  private static function convertir(string $valor, array $col)
  {
    $h = (string) $col['h'];
    switch ($col['t']) {
      case 'num':
      case 'int':
        $n = str_replace([' ', ','], ['', '.'], $valor);
        if (!is_numeric($n)) {
          return static fn (): string => '«' . $h . '» debe ser un número (valor: ' . $valor . ')';
        }

        return $col['t'] === 'int' ? (int) round((float) $n) : (float) $n;
      case 'bool':
        $v = mb_strtolower($valor);
        if (in_array($v, ['si', 'sí', 's', '1', 'true', 'x', 'yes', 'y'], true)) {
          return true;
        }
        if (in_array($v, ['no', 'n', '0', 'false'], true)) {
          return false;
        }

        return static fn (): string => '«' . $h . '» debe ser SI o NO (valor: ' . $valor . ')';
      case 'fecha':
        $f = self::fecha($valor);

        return $f ?? static fn (): string => '«' . $h . '» debe ser una fecha AAAA-MM-DD o DD/MM/AAAA (valor: ' . $valor . ')';
    }

    return $valor;
  }

  /** Acepta AAAA-MM-DD[ HH:MM[:SS]], DD/MM/AAAA[ HH:MM[:SS]] y el número de serie de Excel. */
  private static function fecha(string $v): ?string
  {
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{1,2}):(\d{2})(?::(\d{2}))?)?/', $v, $m)) {
      [$a, $mes, $d] = [(int) $m[1], (int) $m[2], (int) $m[3]];
      $h = [(int) ($m[4] ?? 0), (int) ($m[5] ?? 0), (int) ($m[6] ?? 0)];
    } elseif (preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})(?:\s+(\d{1,2}):(\d{2})(?::(\d{2}))?)?$#', $v, $m)) {
      [$d, $mes, $a] = [(int) $m[1], (int) $m[2], (int) $m[3]];
      $h = [(int) ($m[4] ?? 0), (int) ($m[5] ?? 0), (int) ($m[6] ?? 0)];
    } elseif (is_numeric($v) && (float) $v > 20000 && (float) $v < 100000) {
      // Serial de Excel: días desde 1899-12-30.
      $t = (int) round(((float) $v - 25569) * 86400);

      return gmdate('Y-m-d H:i:s', $t);
    } else {
      return null;
    }
    if (!checkdate($mes, $d, $a) || $h[0] > 23 || $h[1] > 59 || $h[2] > 59) {
      return null;
    }

    return sprintf('%04d-%02d-%02d %02d:%02d:%02d', $a, $mes, $d, $h[0], $h[1], $h[2]);
  }

  private function existeRegistro(string $entidad, string $codigo): bool
  {
    return match ($entidad) {
      'macrofamilias' => $this->existe('MacroFamilias', 'Codigo', $codigo),
      'familias' => $this->existe('Familias', 'Codigo', $codigo),
      'subfamilias' => $this->existe('Subfamilias', 'Subfamilia', $codigo),
      default => $this->existe('Articulos', 'Codigo', $codigo),
    };
  }

  private function existe(string $tabla, string $columna, string $codigo): bool
  {
    $st = $this->pdo->prepare("SELECT 1 FROM [{$tabla}] WHERE RTRIM([{$columna}]) = :c");
    $st->execute(['c' => $codigo]);

    return $st->fetchColumn() !== false;
  }

  /**
   * Comprueba que los códigos a los que apunta la fila existen, para no guardar datos con enlaces rotos.
   *
   * @param array<string, mixed> $data
   */
  private function comprobarReferencias(string $entidad, string $codigo, array $data, bool $existe): ?string
  {
    $debeExistir = function (string $clave, string $tabla, string $columna, string $nombre) use ($data): ?string {
      $v = trim((string) ($data[$clave] ?? ''));
      if ($v !== '' && !$this->existe($tabla, $columna, $v)) {
        return $nombre . ' «' . $v . '» no existe';
      }

      return null;
    };

    if ($entidad === 'macrofamilias' && !preg_match('/^\d{1,5}$/', $codigo)) {
      return 'El código de macrofamilia debe ser un número (valor: ' . $codigo . ')';
    }
    if ($entidad === 'familias') {
      return $debeExistir('macroFamiliaCodigo', 'MacroFamilias', 'Codigo', 'La macrofamilia');
    }
    if ($entidad === 'subfamilias') {
      return $debeExistir('familiaCodigo', 'Familias', 'Codigo', 'La familia');
    }
    if ($entidad !== 'articulos') {
      return null;
    }

    foreach ([
      ['familia', 'Familias', 'Codigo', 'La familia'],
      ['subfamilia', 'Subfamilias', 'Subfamilia', 'La subfamilia'],
      ['agrupacion', 'Agrupaciones', 'Codigo', 'La agrupación'],
      ['proveedorHabitual', 'Proveedores', 'Codigo', 'El proveedor'],
      ['impuestoCodigo', 'Impuestos', 'Codigo', 'El impuesto'],
    ] as [$clave, $tabla, $columna, $nombre]) {
      $p = $debeExistir($clave, $tabla, $columna, $nombre);
      if ($p !== null) {
        return $p;
      }
    }

    // La subfamilia pertenece a una familia: debe coincidir con la del artículo.
    $subfamilia = trim((string) ($data['subfamilia'] ?? ''));
    $familia = trim((string) ($data['familia'] ?? ''));
    if ($subfamilia !== '') {
      if ($familia === '' && $existe) {
        $st = $this->pdo->prepare('SELECT RTRIM([Familia]) FROM [Articulos] WHERE RTRIM([Codigo]) = :c');
        $st->execute(['c' => $codigo]);
        $familia = trim((string) $st->fetchColumn());
      }
      $st = $this->pdo->prepare('SELECT RTRIM([Familia]) FROM [Subfamilias] WHERE RTRIM([Subfamilia]) = :c');
      $st->execute(['c' => $subfamilia]);
      $deSub = trim((string) $st->fetchColumn());
      if ($familia !== '' && $deSub !== '' && strcasecmp($familia, $deSub) !== 0) {
        return 'La subfamilia «' . $subfamilia . '» pertenece a la familia «' . $deSub . '», no a «' . $familia . '»';
      }
    }

    return null;
  }

  /** Para comparar cabeceras y nombres de hoja: sin acentos, mayúsculas ni signos. */
  private static function normalizar(string $texto): string
  {
    $t = mb_strtolower(trim($texto));
    $t = strtr($t, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n', 'à' => 'a', 'è' => 'e', 'ò' => 'o', 'ç' => 'c']);

    return preg_replace('/[^a-z0-9]/', '', $t) ?? $t;
  }
}
