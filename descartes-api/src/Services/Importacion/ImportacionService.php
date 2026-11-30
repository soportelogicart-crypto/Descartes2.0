<?php

declare(strict_types=1);

namespace Descartes\Api\Services\Importacion;

use Descartes\Api\Config\EntityConfig;
use Descartes\Api\Services\MantenimientoService;
use Descartes\Api\Services\Tpv\TpvTecladoService;
use PDO;

/**
 * Importacion masiva (alta de registros nuevos) reutilizando MantenimientoService::create().
 * No sobrescribe: si el codigo ya existe, la fila se omite. En simulacro no escribe nada.
 */
final class ImportacionService
{
  /** Maximo de filas por peticion (el cliente envia lotes de unas 200). */
  public const MAX_FILAS_LOTE = 500;

  private PDO $pdo;
  private MantenimientoService $mantenimiento;
  private TpvTecladoService $teclados;
  private ImportacionTablaService $tablas;

  /** @var array<string, array<string, true>> */
  private array $cacheReferencias = [];

  public function __construct(PDO $pdo, MantenimientoService $mantenimiento)
  {
    $this->pdo = $pdo;
    $this->mantenimiento = $mantenimiento;
    $this->teclados = new TpvTecladoService($pdo);
    $this->tablas = new ImportacionTablaService($pdo);
  }

  /**
   * Hojas y columnas para generar la plantilla y leer el archivo.
   *
   * @return array<string, mixed>
   */
  public function columnas(): array
  {
    $cfg = ImportacionFilaValidator::config();
    $this->tablas->precargar(array_values(array_map(
      static fn (string $e): string => (string) $cfg['hojas'][$e]['tabla'],
      array_filter($cfg['orden'], static fn (string $e): bool => ($cfg['hojas'][$e]['modo'] ?? '') === 'tabla')
    )));
    $hojas = [];
    foreach ($cfg['orden'] as $entidad) {
      $hoja = $cfg['hojas'][$entidad];
      if (($hoja['modo'] ?? '') === 'tabla') {
        // Hoja de tabla completa: las columnas salen de la base de datos; si la tabla no existe, la hoja no se ofrece.
        $def = $this->tablas->definicion((string) $hoja['tabla']);
        if ($def === null) {
          continue;
        }
        $hoja['columnas'] = $def['columnas'];
        $hoja['claveCodigo'] = $def['pk'][0] ?? '';
        $hoja['clavesCompuestas'] = $def['pk'];
      }
      $permiso = ImportacionFilaValidator::permisoDe($entidad);
      $hojas[] = array_merge(['entidad' => $entidad], $hoja, [
        'modulo' => $permiso['modulo'] ?? '',
        'permiso' => $permiso['accion'] ?? 'crear',
      ]);
    }

    return ['hojas' => $hojas, 'instrucciones' => $cfg['instrucciones']];
  }

  /**
   * @param list<array{fila?: int, datos?: array<string, mixed>}> $filas
   * @param array<string, mixed> $contexto  codigos del propio archivo (solo se usan en simulacro)
   * @return array{
   *   entidad: string, hoja: string, simulacro: bool, total: int, creadas: int, omitidas: int,
   *   errores: list<array{hoja: string, fila: int, campo: string, mensaje: string}>,
   *   avisos: list<array{hoja: string, fila: int, campo: string, mensaje: string}>
   * }
   */
  public function importar(
    string $entidad,
    array $filas,
    bool $simulacro,
    array $contexto = [],
    string $empresaCodigo = '',
    array $opciones = []
  ): array {
    $hoja = ImportacionFilaValidator::hoja($entidad);
    if ($hoja === null) {
      throw new \InvalidArgumentException('Esta entidad no se puede importar');
    }
    if (count($filas) > self::MAX_FILAS_LOTE) {
      throw new \InvalidArgumentException('Demasiadas filas en una peticion (maximo ' . self::MAX_FILAS_LOTE . ')');
    }

    if (($hoja['modo'] ?? '') === 'tabla') {
      return $this->tablas->importar($entidad, $hoja, $filas, $simulacro, $opciones);
    }

    if (($hoja['modo'] ?? '') === 'contadores') {
      return $this->importarContadores($entidad, $hoja, $filas, $simulacro, $contexto);
    }
    if (($hoja['modo'] ?? '') === 'teclados') {
      return $this->importarTeclados($entidad, $hoja, $filas, $simulacro, $contexto);
    }

    $nombreHoja = (string) $hoja['hoja'];
    $claveCodigo = (string) $hoja['claveCodigo'];
    $limites = $this->limitesBd($entidad, $hoja);
    $codigoNumerico = ($limites[$claveCodigo]['tipo'] ?? '') === 'int';
    $numeracion = !empty($hoja['codigoAutomatico']) && $this->numeracionAutomatica($entidad, $empresaCodigo);

    if ($simulacro) {
      $this->mantenimiento->setFamiliasSimuladas($this->familiasDelContexto($contexto));
      $this->mantenimiento->setAlmacenesSimulados((array) ($contexto['almacenes'] ?? []));
    }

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

    /** @var array<string, int> $codigosVistos */
    $codigosVistos = [];
    /** @var array<string, array<string, int>> $unicosVistos */
    $unicosVistos = [];

    foreach (array_values($filas) as $i => $item) {
      $fila = (int) ($item['fila'] ?? ($i + 2));
      $datosCrudos = is_array($item['datos'] ?? null) ? $item['datos'] : [];

      $validada = ImportacionFilaValidator::validar($hoja, $datosCrudos, $limites);
      $errFila = $validada['errores'];
      $datos = $validada['datos'];

      $codigo = trim((string) ($datos[$claveCodigo] ?? ''));
      $codigoRellenado = ImportacionFilaValidator::textoCelda($datosCrudos[$claveCodigo] ?? null) !== '';
      // Si la hoja exige el codigo, el validador ya avisa de la celda vacia.
      if ($codigo === '' && !$codigoRellenado && !$numeracion && !empty($hoja['codigoAutomatico'])) {
        $errFila[] = [
          'campo' => $claveCodigo,
          'mensaje' => 'El codigo es obligatorio (la tienda no tiene numeracion automatica activa)',
        ];
      }

      if ($errFila === []) {
        $errFila = $this->comprobarReferencias($hoja, $datos, $simulacro, $contexto);
      }

      if ($errFila === [] && $codigo !== '') {
        $clave = ImportacionFilaValidator::normalizarCodigo($codigo);
        if (isset($codigosVistos[$clave])) {
          $errFila[] = [
            'campo' => $claveCodigo,
            'mensaje' => "Codigo repetido en el archivo (ya aparece en la fila {$codigosVistos[$clave]})",
          ];
        }
      }
      if ($errFila === []) {
        foreach ($hoja['unicos'] ?? [] as $campoUnico) {
          $valor = trim((string) ($datos[$campoUnico] ?? ''));
          if ($valor === '') {
            continue;
          }
          $k = mb_strtolower($valor, 'UTF-8');
          if (isset($unicosVistos[$campoUnico][$k])) {
            $errFila[] = [
              'campo' => (string) $campoUnico,
              'mensaje' => "{$this->cabeceraDe($hoja, (string) $campoUnico)} repetido en el archivo (fila {$unicosVistos[$campoUnico][$k]})",
            ];
          }
        }
      }

      if ($errFila !== []) {
        foreach ($errFila as $e) {
          $res['errores'][] = $this->errorFila($nombreHoja, $fila, $e['campo'], $e['mensaje']);
        }
        continue;
      }

      if ($codigo !== '') {
        $codigosVistos[ImportacionFilaValidator::normalizarCodigo($codigo)] = $fila;
        if ($this->existeCodigo($entidad, $codigo, $codigoNumerico)) {
          $res['omitidas']++;
          $res['avisos'][] = $this->errorFila($nombreHoja, $fila, $claveCodigo, 'Ya existe, se omite (no se modifica)');
          continue;
        }
      }
      foreach ($hoja['unicos'] ?? [] as $campoUnico) {
        $valor = trim((string) ($datos[$campoUnico] ?? ''));
        if ($valor !== '') {
          $unicosVistos[$campoUnico][mb_strtolower($valor, 'UTF-8')] = $fila;
        }
      }

      try {
        $this->aplicarEmpresa($entidad, $datos, $empresaCodigo);
        if ($simulacro) {
          $paraValidar = $datos;
          if ($codigo === '') {
            $paraValidar[$claveCodigo] = '~auto';
          }
          $this->mantenimiento->validarAltaImportacion($entidad, $paraValidar);
        } else {
          $this->mantenimiento->create($entidad, $datos, ['importacion' => true]);
        }
        $res['creadas']++;
        foreach ($this->avisosReferencia($hoja, $datos, $nombreHoja, $fila) as $aviso) {
          $res['avisos'][] = $aviso;
        }
      } catch (\InvalidArgumentException $e) {
        $res['errores'][] = $this->errorFila($nombreHoja, $fila, '', $e->getMessage());
      } catch (\PDOException $e) {
        $mensaje = 'No se pudo grabar la fila';
        if (($_ENV['APP_ENV'] ?? '') === 'local') {
          $mensaje .= ': ' . $e->getMessage();
        }
        $res['errores'][] = $this->errorFila($nombreHoja, $fila, '', $mensaje);
      }
    }

    if ($simulacro) {
      $this->mantenimiento->setFamiliasSimuladas([]);
      $this->mantenimiento->setAlmacenesSimulados([]);
    }

    return $res;
  }

  /**
   * Contadores de documentos por tienda (Empresas_Ges): no crea, actualiza y solo SUBE cada contador.
   *
   * @param array<string, mixed> $hoja
   * @param list<array{fila?: int, datos?: array<string, mixed>}> $filas
   * @param array<string, mixed> $contexto
   * @return array<string, mixed> mismo formato que importar()
   */
  private function importarContadores(string $entidad, array $hoja, array $filas, bool $simulacro, array $contexto): array
  {
    $nombreHoja = (string) $hoja['hoja'];
    $claveCodigo = (string) $hoja['claveCodigo'];
    $limites = $this->limitesBd('tiendas', $hoja);
    $camposTienda = (array) (EntityConfig::get('tiendas')['fields'] ?? []);

    // clave de la hoja => columna de Empresas_Ges (solo las que existen en esta base de datos)
    $contadores = [];
    foreach ($hoja['columnas'] as $col) {
      $clave = (string) $col['clave'];
      if ($clave !== $claveCodigo && isset($camposTienda[$clave], $limites[$clave])) {
        $contadores[$clave] = (string) $camposTienda[$clave];
      }
    }

    $enContexto = [];
    foreach ((array) ($contexto['tiendas'] ?? []) as $codigo) {
      $codigo = trim((string) $codigo);
      if ($codigo !== '') {
        $enContexto[ImportacionFilaValidator::normalizarCodigo($codigo)] = true;
      }
    }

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

    /** @var array<string, int> $vistos */
    $vistos = [];
    foreach (array_values($filas) as $i => $item) {
      $fila = (int) ($item['fila'] ?? ($i + 2));
      $datosCrudos = is_array($item['datos'] ?? null) ? $item['datos'] : [];
      $validada = ImportacionFilaValidator::validar($hoja, $datosCrudos, $limites);
      $errFila = $validada['errores'];
      $datos = $validada['datos'];
      $codigo = trim((string) ($datos[$claveCodigo] ?? ''));
      $codigoReal = null;

      if ($errFila === []) {
        $indicados = 0;
        foreach ($contadores as $clave => $_columna) {
          if (!isset($datos[$clave])) {
            continue;
          }
          $indicados++;
          if ((int) $datos[$clave] < 0) {
            $errFila[] = [
              'campo' => $clave,
              'mensaje' => $this->cabeceraDe($hoja, $clave) . ' no puede ser negativo',
            ];
          }
        }
        if ($indicados === 0 && $errFila === []) {
          $errFila[] = ['campo' => '', 'mensaje' => 'Indique al menos un contador'];
        }
      }

      if ($errFila === [] && $codigo !== '') {
        $clave = ImportacionFilaValidator::normalizarCodigo($codigo);
        if (isset($vistos[$clave])) {
          $errFila[] = [
            'campo' => $claveCodigo,
            'mensaje' => "Tienda repetida en el archivo (ya aparece en la fila {$vistos[$clave]})",
          ];
        }
      }

      if ($errFila === []) {
        $codigoReal = $this->buscarCodigoTienda($codigo);
        $nuevaEnArchivo = isset($enContexto[ImportacionFilaValidator::normalizarCodigo($codigo)]);
        if ($codigoReal === null && !($simulacro && $nuevaEnArchivo)) {
          $errFila[] = [
            'campo' => $claveCodigo,
            'mensaje' => $this->mensajeReferencia((string) $this->cabeceraDe($hoja, $claveCodigo), $codigo, 'tiendas'),
          ];
        }
      }

      if ($errFila !== []) {
        foreach ($errFila as $e) {
          $res['errores'][] = $this->errorFila($nombreHoja, $fila, $e['campo'], $e['mensaje']);
        }
        continue;
      }
      $vistos[ImportacionFilaValidator::normalizarCodigo($codigo)] = $fila;

      try {
        $actuales = $codigoReal !== null ? $this->contadoresActuales($codigoReal, $contadores) : [];
        $subir = [];
        foreach ($contadores as $clave => $columna) {
          if (!isset($datos[$clave])) {
            continue;
          }
          $nuevo = (int) $datos[$clave];
          $actual = (int) ($actuales[$clave] ?? 0);
          if ($nuevo > $actual) {
            $subir[$columna] = $nuevo;
          } elseif ($nuevo < $actual) {
            $res['avisos'][] = $this->errorFila(
              $nombreHoja,
              $fila,
              $clave,
              $this->cabeceraDe($hoja, $clave) . ": el valor del Excel ({$nuevo}) es menor que el actual ({$actual}); se mantiene el actual"
            );
          }
        }

        if ($subir === []) {
          $res['omitidas']++;
          $res['avisos'][] = $this->errorFila(
            $nombreHoja,
            $fila,
            $claveCodigo,
            'Los contadores indicados ya son iguales o mayores en la tienda, no se modifica nada'
          );
          continue;
        }

        if (!$simulacro && $codigoReal !== null) {
          $sets = [];
          $params = ['codigo' => $codigoReal];
          $n = 0;
          foreach ($subir as $columna => $valor) {
            $sets[] = "[{$columna}] = :v{$n}";
            $params['v' . $n] = $valor;
            $n++;
          }
          $stmt = $this->pdo->prepare(
            'UPDATE [Empresas_Ges] SET ' . implode(', ', $sets) . ' WHERE RTRIM([Codigo]) = :codigo'
          );
          $stmt->execute($params);
        }
        $res['creadas']++;
      } catch (\PDOException $e) {
        $mensaje = 'No se pudo actualizar la tienda';
        if (($_ENV['APP_ENV'] ?? '') === 'local') {
          $mensaje .= ': ' . $e->getMessage();
        }
        $res['errores'][] = $this->errorFila($nombreHoja, $fila, '', $mensaje);
      }
    }

    return $res;
  }

  /**
   * Teclados tactiles (DefPlusC + DefPlus): una fila por boton. El teclado se crea la primera vez que aparece
   * y los botones ya existentes se omiten. Usa TpvTecladoService, la misma logica que el editor del TPV.
   *
   * @param array<string, mixed> $hoja
   * @param list<array{fila?: int, datos?: array<string, mixed>}> $filas
   * @param array<string, mixed> $contexto
   * @return array<string, mixed> mismo formato que importar()
   */
  private function importarTeclados(string $entidad, array $hoja, array $filas, bool $simulacro, array $contexto): array
  {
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

    /** @var array<string, int> $vistos clave teclado|nivel|posicion => fila */
    $vistos = [];
    /** @var array<string, true> $teclados codigos ya creados o comprobados en esta importacion */
    $tecladosTratados = [];
    foreach (array_values($filas) as $i => $item) {
      $fila = (int) ($item['fila'] ?? ($i + 2));
      $datosCrudos = is_array($item['datos'] ?? null) ? $item['datos'] : [];
      $validada = ImportacionFilaValidator::validar($hoja, $datosCrudos, []);
      $errFila = $validada['errores'];
      $datos = $validada['datos'];

      // Excel quita los ceros a la izquierda: 1 -> 001, y el nivel va en grupos de 3 cifras.
      if (isset($datos['teclado']) && ctype_digit((string) $datos['teclado'])) {
        $datos['teclado'] = str_pad((string) $datos['teclado'], 3, '0', STR_PAD_LEFT);
      }
      if (isset($datos['nivel']) && ctype_digit((string) $datos['nivel'])) {
        $datos['nivel'] = str_pad((string) $datos['nivel'], (int) ceil(strlen((string) $datos['nivel']) / 3) * 3, '0', STR_PAD_LEFT);
      }

      if ($errFila === []) {
        $errFila = $this->validarBotonTeclado($datos);
      }
      if ($errFila === []) {
        $errFila = $this->comprobarReferencias($hoja, $datos, $simulacro, $contexto);
      }
      if ($errFila === []) {
        $clave = $datos['teclado'] . '|' . $datos['nivel'] . '|' . $datos['posicion'];
        if (isset($vistos[$clave])) {
          $errFila[] = [
            'campo' => 'posicion',
            'mensaje' => "Boton repetido en el archivo (ya aparece en la fila {$vistos[$clave]})",
          ];
        } else {
          $vistos[$clave] = $fila;
        }
      }

      if ($errFila !== []) {
        foreach ($errFila as $e) {
          $res['errores'][] = $this->errorFila($nombreHoja, $fila, $e['campo'], $e['mensaje']);
        }
        continue;
      }

      $teclado = (string) $datos['teclado'];
      $nivel = (string) $datos['nivel'];
      $posicion = (int) $datos['posicion'];
      if ($this->teclados->posicionOcupada($teclado, $nivel, $posicion)) {
        $res['omitidas']++;
        $res['avisos'][] = $this->errorFila($nombreHoja, $fila, 'posicion', 'Ya hay un boton en esa posicion, se omite (no se modifica)');
        continue;
      }

      try {
        if (!isset($tecladosTratados[$teclado])) {
          if (!$simulacro && !$this->teclados->existePlantilla($teclado)) {
            $nombre = trim((string) ($datos['nombreTeclado'] ?? ''));
            $this->teclados->crearPlantilla($teclado, $nombre !== '' ? $nombre : null);
          }
          $tecladosTratados[$teclado] = true;
        }
        if (!$simulacro) {
          $this->teclados->guardarBoton($teclado, $nivel, $posicion, [
            'tipo' => ImportacionFilaValidator::normalizarCabecera((string) $datos['tipo']),
            'articulo' => (string) ($datos['articulo'] ?? ''),
            'texto' => (string) ($datos['texto'] ?? ''),
            'etiqueta1' => (string) ($datos['etiqueta1'] ?? ''),
            'etiqueta2' => (string) ($datos['etiqueta2'] ?? ''),
            'etiqueta3' => (string) ($datos['etiqueta3'] ?? ''),
            'icono' => (string) ($datos['icono'] ?? ''),
            'colorFondo' => $datos['colorFondo'] ?? null,
            'colorTexto' => $datos['colorTexto'] ?? null,
            'pedirPrecio' => !empty($datos['pedirPrecio']),
          ]);
        }
        $res['creadas']++;
      } catch (\InvalidArgumentException | \RuntimeException $e) {
        $res['errores'][] = $this->errorFila($nombreHoja, $fila, '', $e->getMessage());
      } catch (\PDOException $e) {
        $mensaje = 'No se pudo grabar el boton';
        if (($_ENV['APP_ENV'] ?? '') === 'local') {
          $mensaje .= ': ' . $e->getMessage();
        }
        $res['errores'][] = $this->errorFila($nombreHoja, $fila, '', $mensaje);
      }
    }

    return $res;
  }

  /**
   * Reglas de un boton de teclado tactil (las mismas que TpvTecladoService::guardarBoton).
   * Normaliza el color a #rrggbb y deja vacio el articulo o el texto que no aplican al tipo.
   *
   * @param array<string, mixed> $datos
   * @return list<array{campo: string, mensaje: string}>
   */
  private function validarBotonTeclado(array &$datos): array
  {
    $errores = [];
    $teclado = (string) ($datos['teclado'] ?? '');
    $nivel = (string) ($datos['nivel'] ?? '');
    $posicion = (int) ($datos['posicion'] ?? -1);
    $tipo = ImportacionFilaValidator::normalizarCabecera((string) ($datos['tipo'] ?? ''));

    if (!preg_match('/^\d{3}$/', $teclado)) {
      $errores[] = ['campo' => 'teclado', 'mensaje' => 'El teclado debe tener 3 cifras (por ejemplo 001)'];
    }
    if (!preg_match('/^\d{3}(\d{3}){0,2}$/', $nivel)) {
      $errores[] = ['campo' => 'nivel', 'mensaje' => 'El nivel debe ser 000 o el codigo de los grupos hasta llegar (por ejemplo 001 o 001301)'];
    }
    $maxPosicion = $nivel === '000' ? 7 : 13;
    if ($posicion < 0 || $posicion > $maxPosicion) {
      $errores[] = ['campo' => 'posicion', 'mensaje' => "La posicion debe estar entre 0 y {$maxPosicion} en el nivel {$nivel}"];
    }
    if (!in_array($tipo, ['articulo', 'texto', 'grupo'], true)) {
      $errores[] = ['campo' => 'tipo', 'mensaje' => 'El tipo debe ser articulo, texto o grupo'];
    }
    if ($errores !== []) {
      return $errores;
    }

    if ($nivel === '000' && $tipo !== 'grupo') {
      return [['campo' => 'tipo', 'mensaje' => 'En el nivel 000 (pantalla de grupos) solo se admite el tipo grupo']];
    }

    $articulo = trim((string) ($datos['articulo'] ?? ''));
    $texto = trim((string) ($datos['texto'] ?? ''));
    $etiquetas = trim((string) ($datos['etiqueta1'] ?? '')) . trim((string) ($datos['etiqueta2'] ?? ''))
      . trim((string) ($datos['etiqueta3'] ?? ''));
    $tieneImagen = trim((string) ($datos['icono'] ?? '')) !== '';

    if ($tipo === 'articulo' && $articulo === '') {
      $errores[] = ['campo' => 'articulo', 'mensaje' => 'Indique el articulo del boton (tipo articulo)'];
    }
    if ($tipo === 'texto' && $texto === '') {
      $errores[] = ['campo' => 'texto', 'mensaje' => 'Indique el texto del boton (tipo texto)'];
    }
    if ($tipo === 'grupo' && $etiquetas === '' && !$tieneImagen) {
      $errores[] = ['campo' => 'etiqueta1', 'mensaje' => 'El grupo necesita un texto o una imagen'];
    }
    if ($tipo === 'grupo' && strlen($nivel) + 3 > 9) {
      $errores[] = ['campo' => 'nivel', 'mensaje' => 'No se pueden crear mas niveles de grupos dentro de este grupo'];
    }
    $datos['articulo'] = $tipo === 'articulo' ? $articulo : '';
    $datos['texto'] = $tipo === 'texto' ? $texto : '';

    foreach (['colorFondo', 'colorTexto'] as $campo) {
      $valor = trim((string) ($datos[$campo] ?? ''));
      if ($valor === '') {
        $datos[$campo] = null;
      } elseif (preg_match('/^#?([0-9a-fA-F]{6})$/', $valor, $m)) {
        $datos[$campo] = '#' . strtolower($m[1]);
      } else {
        $errores[] = ['campo' => $campo, 'mensaje' => 'El color debe ser #RRGGBB (por ejemplo #ff8800)'];
      }
    }

    return $errores;
  }

  /** Codigo tal como esta guardado en Empresas_Ges ("01" y "1" se tratan como la misma tienda). */
  private function buscarCodigoTienda(string $codigo): ?string
  {
    $variantes = [trim($codigo)];
    if (ctype_digit($variantes[0])) {
      $sin = ltrim($variantes[0], '0');
      $variantes[] = $sin === '' ? '0' : $sin;
    }
    $variantes = array_values(array_unique($variantes));
    $placeholders = [];
    $params = [];
    foreach ($variantes as $i => $v) {
      $placeholders[] = ':c' . $i;
      $params['c' . $i] = $v;
    }
    $stmt = $this->pdo->prepare(sprintf(
      'SELECT RTRIM([Codigo]) FROM [Empresas_Ges] WHERE RTRIM([Codigo]) IN (%s)',
      implode(', ', $placeholders)
    ));
    $stmt->execute($params);
    $real = $stmt->fetchColumn();

    return $real === false ? null : (string) $real;
  }

  /**
   * @param array<string, string> $contadores clave => columna
   * @return array<string, int> clave => valor actual
   */
  private function contadoresActuales(string $codigoTienda, array $contadores): array
  {
    if ($contadores === []) {
      return [];
    }
    $columnas = array_map(static fn (string $c): string => "[{$c}]", array_values($contadores));
    $stmt = $this->pdo->prepare(
      'SELECT ' . implode(', ', $columnas) . ' FROM [Empresas_Ges] WHERE RTRIM([Codigo]) = :codigo'
    );
    $stmt->execute(['codigo' => $codigoTienda]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!is_array($row)) {
      return [];
    }
    $row = array_change_key_case($row, CASE_LOWER);
    $out = [];
    foreach ($contadores as $clave => $columna) {
      $out[$clave] = (int) ($row[strtolower($columna)] ?? 0);
    }

    return $out;
  }

  /**
   * Avisos (no errores) de columnas con "refAviso": el codigo no existe todavia, pero la fila se importa.
   *
   * @param array<string, mixed> $hoja
   * @param array<string, mixed> $datos
   * @return list<array{hoja: string, fila: int, campo: string, mensaje: string}>
   */
  private function avisosReferencia(array $hoja, array $datos, string $nombreHoja, int $fila): array
  {
    $avisos = [];
    foreach ($hoja['columnas'] as $col) {
      $ref = $col['refAviso'] ?? null;
      $clave = (string) $col['clave'];
      if ($ref === null || !isset($datos[$clave])) {
        continue;
      }
      $valor = trim((string) $datos[$clave]);
      if ($valor === '') {
        continue;
      }
      if (!isset($this->referencias((string) $ref)[ImportacionFilaValidator::normalizarCodigo($valor)])) {
        $avisos[] = $this->errorFila(
          $nombreHoja,
          $fila,
          $clave,
          "{$col['cabecera']} \"{$valor}\" todavia no existe (Mantenimiento > Usuarios). Se importa igualmente; cree el usuario despues"
        );
      }
    }

    return $avisos;
  }

  /**
   * @param array<string, mixed> $datos
   */
  private function aplicarEmpresa(string $entidad, array &$datos, string $empresaCodigo): void
  {
    $empresaCodigo = trim($empresaCodigo);
    if ($empresaCodigo === '') {
      return;
    }
    if ($entidad === 'clientes') {
      $datos['tiendaCodigo'] = $empresaCodigo;
    } elseif ($entidad === 'proveedores' || $entidad === 'articulos') {
      $datos['empresaCodigo'] = $empresaCodigo;
    }
  }

  /**
   * @param array<string, mixed> $hoja
   * @param array<string, mixed> $datos
   * @param array<string, mixed> $contexto
   * @return list<array{campo: string, mensaje: string}>
   */
  private function comprobarReferencias(array $hoja, array $datos, bool $simulacro, array $contexto): array
  {
    $errores = [];
    foreach ($hoja['columnas'] as $col) {
      $ref = $col['ref'] ?? null;
      $clave = (string) $col['clave'];
      if ($ref === null || !isset($datos[$clave])) {
        continue;
      }
      $valor = trim((string) $datos[$clave]);
      if ($valor === '') {
        continue;
      }
      $norm = ImportacionFilaValidator::normalizarCodigo($valor);
      if (isset($this->referencias((string) $ref)[$norm])) {
        continue;
      }
      if ($simulacro && isset($this->referenciasContexto((string) $ref, $contexto)[$norm])) {
        continue;
      }
      $errores[] = [
        'campo' => $clave,
        'mensaje' => $this->mensajeReferencia((string) $col['cabecera'], $valor, (string) $ref),
      ];
    }

    return $errores;
  }

  private function mensajeReferencia(string $cabecera, string $valor, string $ref): string
  {
    $donde = [
      'macrofamilias' => 'Mantenimiento > Macrofamilias o la hoja MacroFamilias',
      'familias' => 'Mantenimiento > Familias o la hoja Familias',
      'subfamilias' => 'Mantenimiento > Subfamilias o la hoja SubFamilias',
      'agrupaciones' => 'Mantenimiento > Agrupaciones',
      'impuestos' => 'Mantenimiento > Impuestos o la hoja Impuestos',
      'formas-pago' => 'Mantenimiento > Formas de pago o la hoja Formas de pago',
      'proveedores' => 'Mantenimiento > Proveedores o la hoja Proveedores',
      'almacenes' => 'Mantenimiento > Almacenes o la hoja Almacenes',
      'tiendas' => 'Mantenimiento > Tiendas o la hoja Tiendas',
      'trabajadores' => 'Mantenimiento > Trabajadores o la hoja Vendedores',
      'tipos-calculo-fidelizacion' => 'Configuracion > Fidelizacion',
      'articulos' => 'Mantenimiento > Articulos o la hoja Articulos',
      'teclados-tpv' => 'la hoja Teclados TPV',
    ][$ref] ?? 'Mantenimiento';

    return "{$cabecera} \"{$valor}\" no existe ({$donde})";
  }

  /**
   * @return array<string, true>
   */
  private function referencias(string $ref): array
  {
    if (isset($this->cacheReferencias[$ref])) {
      return $this->cacheReferencias[$ref];
    }
    $set = [];
    if ($ref === 'teclados-tpv') {
      // Los teclados no son una entidad de mantenimiento: su cabecera es DefPlusC.
      foreach ($this->pdo->query('SELECT RTRIM(H_GENERAL) FROM DefPlusC')->fetchAll(PDO::FETCH_COLUMN) as $codigo) {
        $set[ImportacionFilaValidator::normalizarCodigo((string) $codigo)] = true;
      }
      $this->cacheReferencias[$ref] = $set;
      return $set;
    }
    $config = EntityConfig::get($ref);
    if ($config !== null) {
      $stmt = $this->pdo->query(sprintf('SELECT [%s] FROM [%s]', $config['primaryKey'], $config['table']));
      if ($stmt !== false) {
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $codigo) {
          $set[ImportacionFilaValidator::normalizarCodigo((string) $codigo)] = true;
        }
      }
    }
    $this->cacheReferencias[$ref] = $set;
    return $set;
  }

  /**
   * Codigos que el propio archivo crearia (impuestos, formas de pago, familias, subfamilias y proveedores).
   *
   * @param array<string, mixed> $contexto
   * @return array<string, true>
   */
  private function referenciasContexto(string $ref, array $contexto): array
  {
    $set = [];
    if ($ref === 'familias') {
      foreach (array_keys($this->familiasDelContexto($contexto)) as $codigo) {
        $set[ImportacionFilaValidator::normalizarCodigo((string) $codigo)] = true;
      }
    } elseif (in_array($ref, [
      'macrofamilias', 'subfamilias', 'proveedores', 'impuestos', 'formas-pago', 'almacenes', 'tiendas', 'trabajadores',
      'articulos', 'teclados-tpv',
    ], true)) {
      foreach ((array) ($contexto[$ref] ?? []) as $codigo) {
        $codigo = trim((string) $codigo);
        if ($codigo !== '') {
          $set[ImportacionFilaValidator::normalizarCodigo($codigo)] = true;
        }
      }
    }
    return $set;
  }

  /**
   * @param array<string, mixed> $contexto
   * @return array<string, string> codigo => macrofamilia
   */
  private function familiasDelContexto(array $contexto): array
  {
    $out = [];
    foreach ((array) ($contexto['familias'] ?? []) as $f) {
      if (!is_array($f)) {
        continue;
      }
      $codigo = trim((string) ($f['codigo'] ?? ''));
      $macro = trim((string) ($f['macroFamiliaCodigo'] ?? ''));
      if ($codigo === '' || $macro === '') {
        continue;
      }
      $out[$codigo] = $macro;
      if (ctype_digit($codigo)) {
        $out[ltrim($codigo, '0') === '' ? '0' : ltrim($codigo, '0')] = $macro;
      }
    }
    return $out;
  }

  private function numeracionAutomatica(string $entidad, string $empresaCodigo): bool
  {
    try {
      $info = match ($entidad) {
        'clientes' => $this->mantenimiento->siguienteCodigoCliente($empresaCodigo),
        'proveedores' => $this->mantenimiento->siguienteCodigoProveedor($empresaCodigo),
        'articulos' => $this->mantenimiento->siguienteCodigoArticulo($empresaCodigo),
        default => ['automatico' => false],
      };
      return !empty($info['automatico']);
    } catch (\Throwable $e) {
      return false;
    }
  }

  private function existeCodigo(string $entidad, string $codigo, bool $codigoNumerico): bool
  {
    $config = EntityConfig::get($entidad);
    if ($config === null) {
      return false;
    }
    $variantes = [trim($codigo)];
    if ($codigoNumerico && ctype_digit($variantes[0])) {
      $sin = ltrim($variantes[0], '0');
      $variantes[] = $sin === '' ? '0' : $sin;
    }
    $variantes = array_values(array_unique($variantes));
    $placeholders = [];
    $params = [];
    foreach ($variantes as $i => $v) {
      $placeholders[] = ':c' . $i;
      $params['c' . $i] = $v;
    }
    $stmt = $this->pdo->prepare(sprintf(
      'SELECT 1 FROM [%s] WHERE RTRIM([%s]) IN (%s)',
      $config['table'],
      $config['primaryKey'],
      implode(', ', $placeholders)
    ));
    $stmt->execute($params);
    return (bool) $stmt->fetchColumn();
  }

  /**
   * Limites reales de las columnas (INFORMATION_SCHEMA) para no aceptar valores que la base rechazaria.
   *
   * @param array<string, mixed> $hoja
   * @return array<string, array{tipo?: string, min?: int, max?: int}>
   */
  private function limitesBd(string $entidad, array $hoja): array
  {
    $config = EntityConfig::get($entidad);
    if ($config === null) {
      return [];
    }
    try {
      $esMysql = $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
      $sql = $esMysql
        ? 'SELECT COLUMN_NAME, DATA_TYPE, CHARACTER_MAXIMUM_LENGTH FROM INFORMATION_SCHEMA.COLUMNS
           WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?'
        : 'SELECT COLUMN_NAME, DATA_TYPE, CHARACTER_MAXIMUM_LENGTH FROM INFORMATION_SCHEMA.COLUMNS
           WHERE TABLE_NAME = ?';
      $stmt = $this->pdo->prepare($sql);
      $stmt->execute([$config['table']]);
      $porColumna = [];
      foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $row = array_change_key_case($row, CASE_LOWER);
        $porColumna[strtolower((string) $row['column_name'])] = $row;
      }
    } catch (\Throwable $e) {
      return [];
    }

    $enteros = [
      'tinyint' => [$esMysql ? -128 : 0, $esMysql ? 127 : 255],
      'smallint' => [-32768, 32767],
      'mediumint' => [-8388608, 8388607],
      'int' => [-2147483648, 2147483647],
    ];

    $limites = [];
    foreach ($hoja['columnas'] as $col) {
      $clave = (string) $col['clave'];
      $sqlCol = $config['fields'][$clave] ?? null;
      $info = $sqlCol !== null ? ($porColumna[strtolower((string) $sqlCol)] ?? null) : null;
      if ($info === null) {
        continue;
      }
      $tipoBd = strtolower((string) ($info['data_type'] ?? ''));
      if (isset($enteros[$tipoBd])) {
        $limites[$clave] = ['tipo' => 'int', 'min' => $enteros[$tipoBd][0], 'max' => $enteros[$tipoBd][1]];
        continue;
      }
      $largo = $info['character_maximum_length'] ?? null;
      if ($largo !== null && (int) $largo > 0 && (int) $largo < 60000) {
        $limites[$clave] = ['max' => (int) $largo];
      }
    }

    return $limites;
  }

  /** @param array<string, mixed> $hoja */
  private function cabeceraDe(array $hoja, string $clave): string
  {
    foreach ($hoja['columnas'] as $col) {
      if ($col['clave'] === $clave) {
        return (string) $col['cabecera'];
      }
    }
    return $clave;
  }

  /** @return array{hoja: string, fila: int, campo: string, mensaje: string} */
  private function errorFila(string $hoja, int $fila, string $campo, string $mensaje): array
  {
    return ['hoja' => $hoja, 'fila' => $fila, 'campo' => $campo, 'mensaje' => $mensaje];
  }
}
