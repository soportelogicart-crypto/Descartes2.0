<?php

declare(strict_types=1);

namespace Descartes\Api\Services\Importacion;

use PDO;

/**
 * Importacion de tablas completas (ventas, stock, codigos de barras, Verifactu...): una fila del Excel = una fila
 * de la tabla, con el mismo nombre de columna. No pasa por MantenimientoService: los datos historicos se copian tal cual.
 *
 * Reglas:
 *  - Las columnas y los tipos salen de INFORMATION_SCHEMA (siempre coinciden con la base de datos real).
 *  - Celda vacia = NULL (o 0 / '' si la columna no admite NULL). Un texto vacio ('') se escribe como la marca "''".
 *  - Si la fila ya existe (misma clave primaria) se omite: nunca se sobrescribe.
 *  - Tablas sin clave primaria: solo se cargan si estan vacias al empezar la hoja (para no duplicar filas).
 */
final class ImportacionTablaService
{
  /** Marca de "texto vacio" en el Excel (una celda vacia significa NULL). */
  public const MARCA_VACIO = "''";

  private const FILAS_POR_CONSULTA_EXISTENCIA = 100;

  private bool $esMysql;

  /** @var array<string, array{columnas: list<array<string, mixed>>, pk: list<string>}|null> */
  private array $esquemas = [];

  public function __construct(private PDO $pdo)
  {
    $this->esMysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
  }

  /**
   * Columnas de la hoja para el cliente (cabeceras del Excel) y clave primaria. Null si la tabla no existe.
   *
   * @return array{columnas: list<array<string, mixed>>, pk: list<string>}|null
   */
  public function definicion(string $tabla): ?array
  {
    $esq = $this->esquema($tabla);
    if ($esq === null) {
      return null;
    }
    $pk = array_map('strtolower', $esq['pk']);
    $columnas = [];
    foreach ($esq['columnas'] as $c) {
      $columnas[] = [
        'clave' => $c['nombre'],
        'cabecera' => $c['nombre'],
        'obligatoria' => in_array(strtolower($c['nombre']), $pk, true),
        'tipo' => match ($c['tipo']) {
          'entero' => 'entero',
          'decimal' => 'decimal',
          default => 'texto',
        },
        'max' => $c['tipo'] === 'texto' ? $c['max'] : null,
        'ejemplo' => '',
        'ayuda' => '',
      ];
    }

    return ['columnas' => $columnas, 'pk' => $esq['pk']];
  }

  /** @param list<string> $tablas  Carga el esquema de varias tablas con una sola consulta (para columnas()). */
  public function precargar(array $tablas): void
  {
    $this->cargarEsquemas($tablas);
  }

  /**
   * @param array<string, mixed> $hoja       definicion de la hoja (Config/importacion.php), con 'tabla'
   * @param list<array{fila?: int, datos?: array<string, mixed>}> $filas
   * @param array<string, mixed> $opciones   columnas (nombres presentes en la cabecera del Excel), inicio (primer lote de la hoja)
   * @return array<string, mixed> mismo formato que ImportacionService::importar()
   */
  public function importar(string $entidad, array $hoja, array $filas, bool $simulacro, array $opciones = []): array
  {
    $tabla = (string) $hoja['tabla'];
    $nombreHoja = (string) $hoja['hoja'];
    $res = [
      'entidad' => $entidad,
      'hoja' => $nombreHoja,
      'simulacro' => $simulacro,
      'total' => count($filas),
      'creadas' => 0,
      'omitidas' => 0,
      'errores' => [],
      'avisos' => [],
    ];

    $esq = $this->esquema($tabla);
    if ($esq === null) {
      throw new \InvalidArgumentException("La tabla {$tabla} no existe en esta base de datos");
    }
    $res['sinClave'] = $esq['pk'] === [];
    $columnas = $esq['columnas'];
    $porNombre = [];
    foreach ($columnas as $c) {
      $porNombre[strtolower($c['nombre'])] = $c;
    }

    // Tabla sin clave primaria: solo se carga si esta vacia al empezar la hoja.
    if ($esq['pk'] === [] && !empty($opciones['inicio']) && $this->tieneFilas($tabla)) {
      $res['omitidas'] = count($filas);
      $res['tablaOmitida'] = true;
      $res['avisos'][] = $this->errorFila(
        $nombreHoja,
        0,
        '',
        "La tabla {$tabla} ya tiene datos y no tiene clave unica: no se importa para no duplicar filas"
      );
      return $res;
    }

    // Columnas de la cabecera del Excel que existen en la tabla (el resto no se toca y la base usa su valor por defecto).
    $presentes = [];
    $pedidas = $opciones['columnas'] ?? null;
    if (!is_array($pedidas) || $pedidas === []) {
      $pedidas = [];
      foreach ($filas as $item) {
        foreach (array_keys(is_array($item['datos'] ?? null) ? $item['datos'] : []) as $k) {
          $pedidas[(string) $k] = true;
        }
      }
      $pedidas = array_keys($pedidas);
    }
    foreach ($pedidas as $nombre) {
      $c = $porNombre[strtolower((string) $nombre)] ?? null;
      if ($c !== null) {
        $presentes[$c['nombre']] = $c;
      }
    }
    if ($presentes === []) {
      throw new \InvalidArgumentException("Ninguna columna de la hoja {$nombreHoja} coincide con la tabla {$tabla}");
    }
    foreach ($esq['pk'] as $pk) {
      if (!isset($presentes[$pk])) {
        throw new \InvalidArgumentException("Falta la columna de clave \"{$pk}\" en la hoja {$nombreHoja}");
      }
    }
    $presentes = array_values($presentes);

    // 1) Validar y convertir cada fila (sin tocar la base).
    /** @var array<int, array{fila: int, valores: list<mixed>, clave: string}> $validas */
    $validas = [];
    /** @var array<string, int> $clavesLote */
    $clavesLote = [];
    $columnasClave = array_map('strtolower', $esq['pk']);
    foreach (array_values($filas) as $i => $item) {
      $fila = (int) ($item['fila'] ?? ($i + 2));
      $crudos = is_array($item['datos'] ?? null) ? $item['datos'] : [];
      $valores = [];
      $errores = [];
      foreach ($presentes as $c) {
        $texto = ImportacionFilaValidator::textoCelda($crudos[$c['nombre']] ?? null);
        if ($texto === '' && in_array(strtolower($c['nombre']), $columnasClave, true)) {
          $errores[] = [$c['nombre'], "{$c['nombre']} forma parte de la clave y no puede ir vacio"];
          $valores[] = null;
          continue;
        }
        [$valor, $error] = $this->convertir($c, $texto);
        if ($error !== null) {
          $errores[] = [$c['nombre'], $error];
        }
        $valores[] = $valor;
      }
      if ($errores === [] && $esq['pk'] !== []) {
        $clave = $this->claveFila($presentes, $valores, $esq['pk']);
        if ($clave === null) {
          $errores[] = [$esq['pk'][0], 'La clave primaria no puede ir vacia'];
        } elseif (isset($clavesLote[$clave])) {
          $errores[] = [$esq['pk'][0], "Clave repetida en el lote (ya aparece en la fila {$clavesLote[$clave]})"];
        } else {
          $clavesLote[$clave] = $fila;
          $validas[$fila] = ['fila' => $fila, 'valores' => $valores, 'clave' => $clave];
        }
      } elseif ($errores === []) {
        $validas[$fila] = ['fila' => $fila, 'valores' => $valores, 'clave' => ''];
      }
      foreach ($errores as [$campo, $mensaje]) {
        $res['errores'][] = $this->errorFila($nombreHoja, $fila, (string) $campo, (string) $mensaje);
      }
    }

    // #region agent log
    self::dbgTabla('tabla:convertidas', ['tabla' => $tabla, 'filas' => count($filas), 'validas' => count($validas), 'errores' => count($res['errores'])]);
    // #endregion
    // 2) Descartar las que ya existen (misma clave primaria).
    if ($esq['pk'] !== [] && $validas !== []) {
      $existentes = $this->clavesExistentes($tabla, $presentes, $esq['pk'], $validas);
      // #region agent log
      self::dbgTabla('tabla:existencia-ok', ['tabla' => $tabla, 'existentes' => count($existentes)]);
      // #endregion
      foreach ($validas as $fila => $v) {
        if (isset($existentes[$v['clave']])) {
          unset($validas[$fila]);
          $res['omitidas']++;
        }
      }
    }

    if ($simulacro || $validas === []) {
      $res['creadas'] = count($validas);
      return $res;
    }

    // 3) Insertar.
    $nombres = array_map(static fn (array $c): string => $c['nombre'], $presentes);
    $sql = 'INSERT INTO [' . $tabla . '] (' . implode(', ', array_map(static fn (string $n): string => "[{$n}]", $nombres))
      . ') VALUES (' . implode(', ', array_fill(0, count($nombres), '?')) . ')';
    $stmt = $this->pdo->prepare($sql);
    $this->pdo->beginTransaction();
    try {
      foreach ($validas as $v) {
        try {
          foreach ($v['valores'] as $n => $valor) {
            if ($valor === null) {
              $stmt->bindValue($n + 1, null, PDO::PARAM_NULL);
            } elseif ($presentes[$n]['tipo'] === 'binario') {
              $stmt->bindValue($n + 1, $valor, PDO::PARAM_LOB);
            } else {
              $stmt->bindValue($n + 1, $valor, PDO::PARAM_STR);
            }
          }
          $stmt->execute();
          $res['creadas']++;
        } catch (\PDOException $e) {
          $res['errores'][] = $this->errorFila($nombreHoja, $v['fila'], '', $this->mensajeBd($e));
        }
      }
      $this->pdo->commit();
    } catch (\Throwable $e) {
      if ($this->pdo->inTransaction()) {
        $this->pdo->rollBack();
      }
      throw $e;
    }

    return $res;
  }

  /**
   * Convierte una celda al valor que se guarda. Devuelve [valor, error].
   *
   * @param array<string, mixed> $c columna
   * @return array{0: mixed, 1: string|null}
   */
  private function convertir(array $c, string $texto): array
  {
    $nombre = (string) $c['nombre'];
    if ($texto === '') {
      if ($c['nullable']) {
        return [null, null];
      }

      return match ($c['tipo']) {
        'texto' => ['', null],
        'entero', 'decimal' => [0, null],
        default => [null, "{$nombre} es obligatoria"],
      };
    }

    if ($texto === self::MARCA_VACIO) {
      if ($c['tipo'] === 'texto' || $c['tipo'] === 'binario') {
        return ['', null];
      }

      return [null, "{$nombre}: la marca de texto vacio solo vale en columnas de texto"];
    }

    switch ($c['tipo']) {
      case 'entero':
        if (!preg_match('/^-?\d+$/', $texto)) {
          return [null, "{$nombre} debe ser un numero entero (valor: {$texto})"];
        }
        if (isset($c['min'], $c['maxValor']) && ((float) $texto < $c['min'] || (float) $texto > $c['maxValor'])) {
          return [null, "{$nombre} fuera de rango ({$c['min']} a {$c['maxValor']}): {$texto}"];
        }

        return [$texto, null];

      case 'decimal':
        if (!preg_match('/^-?\d+(\.\d+)?([eE][-+]?\d+)?$/', $texto)) {
          return [null, "{$nombre} debe ser un numero con punto decimal (valor: {$texto})"];
        }

        return [$texto, null];

      case 'fecha':
        $t = str_replace('T', ' ', $texto);
        if ($c['subtipo'] === 'time') {
          if (!preg_match('/^\d{1,2}:\d{2}(:\d{2}(\.\d{1,7})?)?$/', $t)) {
            return [null, "{$nombre} debe ser una hora hh:mm:ss (valor: {$texto})"];
          }

          return [$t, null];
        }
        if ($c['subtipo'] === 'year') {
          return preg_match('/^\d{4}$/', $t) ? [$t, null] : [null, "{$nombre} debe ser un ano de 4 cifras (valor: {$texto})"];
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}( \d{2}:\d{2}(:\d{2}(\.\d{1,7})?)?)?$/', $t)) {
          return [null, "{$nombre} debe ser una fecha aaaa-mm-dd hh:mm:ss (valor: {$texto})"];
        }

        return [$t, null];

      case 'binario':
        if (!preg_match('/^0x([0-9a-fA-F]{2})*$/', $texto)) {
          return [null, "{$nombre} debe ser un valor binario en hexadecimal (0x...)"];
        }
        $bin = hex2bin(substr($texto, 2));

        return $bin === false ? [null, "{$nombre}: hexadecimal no valido"] : [$bin, null];

      default:
        if (isset($c['max']) && $c['max'] !== null && mb_strlen($texto, 'UTF-8') > (int) $c['max']) {
          return [null, "{$nombre} admite como maximo {$c['max']} caracteres (tiene " . mb_strlen($texto, 'UTF-8') . ')'];
        }

        return [$texto, null];
    }
  }

  /**
   * Clave normalizada de una fila (sin distinguir mayusculas ni espacios finales, como las colaciones de la base).
   *
   * @param list<array<string, mixed>> $presentes
   * @param list<mixed> $valores
   * @param list<string> $pk
   */
  private function claveFila(array $presentes, array $valores, array $pk): ?string
  {
    $partes = [];
    foreach ($pk as $nombrePk) {
      foreach ($presentes as $n => $c) {
        if (strcasecmp($c['nombre'], $nombrePk) !== 0) {
          continue;
        }
        $v = $valores[$n];
        if ($v === null) {
          return null;
        }
        $partes[] = self::normalizarParteClave($c, $v);
      }
    }

    return implode("\x1f", $partes);
  }

  /** @param array<string, mixed> $c */
  private static function normalizarParteClave(array $c, mixed $v): string
  {
    $t = (string) $v;
    if ($c['tipo'] === 'entero' || $c['tipo'] === 'decimal') {
      return is_numeric($t) ? (string) ((float) $t == (int) $t ? (int) $t : (float) $t) : $t;
    }
    if ($c['tipo'] === 'fecha') {
      return preg_replace('/\.0+$/', '', $t) ?? $t;
    }

    return mb_strtolower(rtrim($t), 'UTF-8');
  }

  /**
   * @param list<array<string, mixed>> $presentes
   * @param list<string> $pk
   * @param array<int, array{fila: int, valores: list<mixed>, clave: string}> $validas
   * @return array<string, true> claves que ya existen en la tabla
   */
  private function clavesExistentes(string $tabla, array $presentes, array $pk, array $validas): array
  {
    $indicePk = [];
    foreach ($pk as $nombrePk) {
      foreach ($presentes as $n => $c) {
        if (strcasecmp($c['nombre'], $nombrePk) === 0) {
          $indicePk[] = [$n, $c];
        }
      }
    }
    $columnasPk = implode(', ', array_map(static fn (array $p): string => '[' . $p[1]['nombre'] . ']', $indicePk));
    $condicion = '(' . implode(' AND ', array_map(static fn (array $p): string => '[' . $p[1]['nombre'] . '] = ?', $indicePk)) . ')';

    $existentes = [];
    // #region agent log
    $dbgN = 0;
    // #endregion
    foreach (array_chunk(array_values($validas), self::FILAS_POR_CONSULTA_EXISTENCIA) as $grupo) {
      // #region agent log
      $dbgN++;
      // #endregion
      $sql = "SELECT {$columnasPk} FROM [{$tabla}] WHERE " . implode(' OR ', array_fill(0, count($grupo), $condicion));
      $stmt = $this->pdo->prepare($sql);
      $params = [];
      foreach ($grupo as $v) {
        foreach ($indicePk as [$n, $_c]) {
          $params[] = $v['valores'][$n];
        }
      }
      // #region agent log
      self::dbgTabla('tabla:existencia-chunk-antes', ['tabla' => $tabla, 'chunk' => $dbgN, 'filasChunk' => count($grupo), 'params' => count($params), 'sqlLen' => strlen($sql)]);
      // #endregion
      $stmt->execute($params);
      while (($row = $stmt->fetch(PDO::FETCH_NUM)) !== false) {
        $partes = [];
        foreach ($indicePk as $k => [$_n, $c]) {
          $partes[] = self::normalizarParteClave($c, (string) $row[$k]);
        }
        $existentes[implode("\x1f", $partes)] = true;
      }
      // #region agent log
      self::dbgTabla('tabla:existencia-chunk-despues', ['tabla' => $tabla, 'chunk' => $dbgN, 'acumuladas' => count($existentes)]);
      // #endregion
    }

    return $existentes;
  }

  // #region agent log
  private static function dbgTabla(string $mensaje, array $datos): void
  {
    $ruta = dirname(__DIR__, 3) . '/var/debug-0d3608.ndjson';
    @file_put_contents($ruta, json_encode(['sessionId' => '0d3608', 'timestamp' => (int) (microtime(true) * 1000), 'location' => 'ImportacionTablaService.php', 'message' => $mensaje, 'hypothesisId' => 'F,H,I', 'data' => $datos + ['memMB' => round(memory_get_usage(true) / 1048576, 1), 'picoMB' => round(memory_get_peak_usage(true) / 1048576, 1)]], JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND | LOCK_EX);
  }
  // #endregion

  private function tieneFilas(string $tabla): bool
  {
    $stmt = $this->pdo->query('SELECT 1 FROM [' . $tabla . '] LIMIT 1');

    return $stmt !== false && $stmt->fetchColumn() !== false;
  }

  /** @return array{columnas: list<array<string, mixed>>, pk: list<string>}|null */
  private function esquema(string $tabla): ?array
  {
    $this->cargarEsquemas([$tabla]);

    return $this->esquemas[$tabla] ?? null;
  }

  /** @param list<string> $tablas */
  private function cargarEsquemas(array $tablas): void
  {
    $faltan = array_values(array_filter($tablas, fn (string $t): bool => !array_key_exists($t, $this->esquemas)));
    if ($faltan === []) {
      return;
    }
    $porMinuscula = [];
    foreach ($faltan as $t) {
      $this->esquemas[$t] = null;
      $porMinuscula[strtolower($t)] = $t;
    }
    $ph = implode(', ', array_fill(0, count($faltan), '?'));
    $filtro = $this->esMysql ? 'TABLE_SCHEMA = DATABASE() AND ' : '';
    $minusculas = array_keys($porMinuscula);

    try {
      $stmt = $this->pdo->prepare(
        'SELECT TABLE_NAME, COLUMN_NAME, DATA_TYPE, IS_NULLABLE, CHARACTER_MAXIMUM_LENGTH
         FROM INFORMATION_SCHEMA.COLUMNS
         WHERE ' . $filtro . "LOWER(TABLE_NAME) IN ({$ph}) ORDER BY TABLE_NAME, ORDINAL_POSITION"
      );
      $stmt->execute($minusculas);
      $columnas = [];
      foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $row = array_change_key_case($row, CASE_LOWER);
        $tipoBd = strtolower((string) $row['data_type']);
        // En SQL Server "timestamp" es rowversion: la base lo rellena y no admite valores.
        if (!$this->esMysql && $tipoBd === 'timestamp') {
          continue;
        }
        $tabla = $porMinuscula[strtolower((string) $row['table_name'])] ?? null;
        if ($tabla === null) {
          continue;
        }
        $columnas[$tabla][] = $this->columna((string) $row['column_name'], $tipoBd, strtoupper((string) $row['is_nullable']) === 'YES', $row['character_maximum_length'] ?? null);
      }

      $stmt = $this->pdo->prepare(
        'SELECT k.TABLE_NAME, k.COLUMN_NAME
         FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE k
         JOIN INFORMATION_SCHEMA.TABLE_CONSTRAINTS c
           ON c.CONSTRAINT_NAME = k.CONSTRAINT_NAME AND c.TABLE_NAME = k.TABLE_NAME AND c.TABLE_SCHEMA = k.TABLE_SCHEMA
         WHERE c.CONSTRAINT_TYPE = \'PRIMARY KEY\' AND ' . ($this->esMysql ? 'k.TABLE_SCHEMA = DATABASE() AND ' : '')
        . "LOWER(k.TABLE_NAME) IN ({$ph}) ORDER BY k.TABLE_NAME, k.ORDINAL_POSITION"
      );
      $stmt->execute($minusculas);
      $claves = [];
      foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $row = array_change_key_case($row, CASE_LOWER);
        $tabla = $porMinuscula[strtolower((string) $row['table_name'])] ?? null;
        if ($tabla !== null) {
          $claves[$tabla][] = (string) $row['column_name'];
        }
      }
    } catch (\Throwable $e) {
      return;
    }

    foreach ($columnas as $tabla => $lista) {
      $this->esquemas[$tabla] = ['columnas' => $lista, 'pk' => $claves[$tabla] ?? []];
    }
  }

  /** @return array<string, mixed> */
  private function columna(string $nombre, string $tipoBd, bool $nullable, mixed $largo): array
  {
    $tipo = match (true) {
      in_array($tipoBd, ['tinyint', 'smallint', 'mediumint', 'int', 'integer', 'bigint', 'bit'], true) => 'entero',
      in_array($tipoBd, ['decimal', 'numeric', 'float', 'double', 'real', 'money', 'smallmoney'], true) => 'decimal',
      in_array($tipoBd, ['date', 'datetime', 'datetime2', 'smalldatetime', 'timestamp', 'time', 'year'], true) => 'fecha',
      in_array($tipoBd, ['binary', 'varbinary', 'blob', 'tinyblob', 'mediumblob', 'longblob', 'image'], true) => 'binario',
      default => 'texto',
    };
    $col = ['nombre' => $nombre, 'subtipo' => $tipoBd, 'tipo' => $tipo, 'nullable' => $nullable, 'max' => null];
    if ($tipo === 'texto' && $largo !== null && (int) $largo > 0 && (int) $largo < 60000) {
      $col['max'] = (int) $largo;
    }
    $rangos = [
      'tinyint' => [$this->esMysql ? -128 : 0, $this->esMysql ? 127 : 255],
      'smallint' => [-32768, 32767],
      'mediumint' => [-8388608, 8388607],
      'int' => [-2147483648, 2147483647],
      'integer' => [-2147483648, 2147483647],
      'bigint' => [-9.223372036854775808E18, 9.223372036854775807E18],
      'bit' => [0, 1],
    ];
    if (isset($rangos[$tipoBd])) {
      $col['min'] = $rangos[$tipoBd][0];
      $col['maxValor'] = $rangos[$tipoBd][1];
    }

    return $col;
  }

  private function mensajeBd(\PDOException $e): string
  {
    $texto = $e->getMessage();
    if (str_contains($texto, 'Duplicate entry') || str_contains($texto, 'PRIMARY KEY')) {
      return 'La fila ya existe (clave duplicada)';
    }
    $mensaje = 'No se pudo grabar la fila';
    if (($_ENV['APP_ENV'] ?? '') === 'local') {
      $mensaje .= ': ' . $texto;
    }

    return $mensaje;
  }

  /** @return array{hoja: string, fila: int, campo: string, mensaje: string} */
  private function errorFila(string $hoja, int $fila, string $campo, string $mensaje): array
  {
    return ['hoja' => $hoja, 'fila' => $fila, 'campo' => $campo, 'mensaje' => $mensaje];
  }
}
