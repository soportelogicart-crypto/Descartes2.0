<?php

declare(strict_types=1);

namespace Descartes\Api\Services\Utilidades;

use Descartes\Api\Services\Tpv\TpvTecladoService;
use PDO;

/**
 * Exportación / importación del diseño del teclado táctil (DefPlus) en un libro de Excel.
 *
 * Hoja «Teclas»: una fila por tecla (teclado, nivel, posición, tipo, valor, textos, imagen y colores).
 * Hoja «Teclados»: código y nombre de cada teclado (DefPlusC). Hoja «Instrucciones»: cómo editarlo.
 *
 * Importación: cada fila crea o modifica la tecla de su posición; lo que no aparece en el libro no se toca
 * (para quitar una tecla hay que ponerle el tipo «Borrar»). Todo va en una transacción: si hay algún error
 * no se guarda nada, y «simular» deja el mismo informe sin guardar. Las teclas de familia y subfamilia
 * guardan solo el código: sus productos salen del catálogo cada vez que se abre la tecla.
 */
final class TecladoExcelService
{
  private const HOJA_TECLAS = 'Teclas';
  private const HOJA_TECLADOS = 'Teclados';
  private const HOJA_AYUDA = 'Instrucciones';

  private const MAX_ERRORES_DETALLE = 100;

  /** Tipos de tecla tal como se escriben en Excel. */
  private const TIPO_ARTICULO = 'Artículo';
  private const TIPO_TEXTO = 'Texto';
  private const TIPO_GRUPO = 'Grupo';
  private const TIPO_FAMILIA = 'Familia';
  private const TIPO_SUBFAMILIA = 'Subfamilia';
  private const TIPO_BORRAR = 'Borrar';

  private PDO $pdo;
  private TpvTecladoService $teclado;

  /** @var array<string, string|null> */
  private array $descripcionArticulos = [];

  public function __construct(PDO $pdo, TpvTecladoService $teclado)
  {
    $this->pdo = $pdo;
    $this->teclado = $teclado;
  }

  /* ------------------------------------------------------------------ exportación */

  /**
   * Escribe el libro en $ruta. Sin $general se exportan todos los teclados.
   *
   * @return array{teclados: int, teclas: int}
   */
  public function exportar(string $ruta, ?string $general = null): array
  {
    $general = $general !== null && trim($general) !== '' ? trim($general) : null;

    $teclados = $this->teclado->listarPlantillas();
    if ($general !== null) {
      $teclados = array_values(array_filter($teclados, static fn (array $t): bool => $t['codigo'] === $general));
      if ($teclados === []) {
        throw new \InvalidArgumentException('El teclado «' . $general . '» no existe');
      }
    }

    $filas = [];
    foreach ($this->teclado->listarTeclas($general) as $t) {
      $fila = $this->filaTecla($t['general'], $t['nivel'], $t['boton']);
      if ($fila !== null) {
        $filas[] = $fila;
      }
    }

    $xlsx = new XlsxWriter();
    $xlsx->anadirHoja(
      self::HOJA_TECLAS,
      [
        'Teclado', 'Nivel', 'Posición', 'Tipo', 'Valor', 'Etiqueta 1', 'Etiqueta 2', 'Etiqueta 3', 'Imagen',
        'Color fondo', 'Color texto', 'Pedir precio',
        'Descripción del valor', 'Tecla', 'Abre el nivel', 'Obligatorios', 'Opcionales',
      ],
      $filas,
      [10, 10, 10, 13, 20, 14, 14, 14, 30, 13, 13, 12, 34, 8, 14, 16, 16],
      [12, 13, 14, 15, 16]
    );

    $xlsx->anadirHoja(
      self::HOJA_TECLADOS,
      ['Código', 'Nombre'],
      array_map(static fn (array $t): array => [$t['codigo'], $t['nombre']], $teclados),
      [12, 40]
    );

    $xlsx->anadirHoja(self::HOJA_AYUDA, ['Cómo usar este libro'], array_map(static fn (string $l): array => [$l], $this->instrucciones()), [120]);
    $xlsx->guardar($ruta);

    return ['teclados' => count($teclados), 'teclas' => count($filas)];
  }

  /**
   * @param array<string, mixed> $b
   * @return list<mixed>|null
   */
  private function filaTecla(string $general, string $nivel, array $b): ?array
  {
    $esRaiz = $nivel === '000';
    $tipo = (string) ($b['tipo'] ?? 'vacio');
    $valor = null;
    $descripcion = null;
    $abre = null;

    if ($esRaiz) {
      if (empty($b['visible'])) {
        return null; // Un grupo sin texto ni imagen no se ve en la caja.
      }
      $tipoExcel = self::TIPO_GRUPO;
      $abre = (string) ($b['nivelDestino'] ?? '');
    } else {
      switch (true) {
        case $tipo === 'articulo':
          $tipoExcel = self::TIPO_ARTICULO;
          $valor = (string) ($b['articulo'] ?? '');
          $descripcion = $this->descripcionArticulo($valor);
          break;
        case $tipo === 'texto':
          $tipoExcel = self::TIPO_TEXTO;
          $valor = (string) ($b['texto'] ?? '');
          break;
        case ($b['asignacion'] ?? null) === 'familia':
          $tipoExcel = self::TIPO_FAMILIA;
          $valor = (string) ($b['codigoAsignado'] ?? '');
          $descripcion = $this->teclado->descripcionFamilia($valor);
          $abre = 'Automático';
          break;
        case ($b['asignacion'] ?? null) === 'subfamilia':
          $tipoExcel = self::TIPO_SUBFAMILIA;
          $valor = (string) ($b['codigoAsignado'] ?? '');
          $descripcion = $this->teclado->descripcionSubfamilia($valor);
          $abre = 'Automático';
          break;
        case $tipo === 'grupo' || $tipo === 'grupoVuelta':
          $tipoExcel = self::TIPO_GRUPO;
          $abre = (string) ($b['nivelDestino'] ?? '');
          break;
        default:
          return null;
      }
    }

    return [
      $general,
      $nivel,
      (int) $b['posicion'] + 1,
      $tipoExcel,
      $valor,
      $b['etiqueta1'] ?? null,
      $b['etiqueta2'] ?? null,
      $b['etiqueta3'] ?? null,
      $b['icono'] ?? null,
      $b['colorFondo'] ?? null,
      $b['colorTexto'] ?? null,
      $tipoExcel === self::TIPO_ARTICULO ? (!empty($b['pedirPrecio']) ? 'SI' : 'NO') : null,
      $descripcion,
      (int) ($b['tecla'] ?? 0),
      $abre,
      !empty($b['obligatorios']) ? implode(', ', $b['obligatorios']) : null,
      !empty($b['opcionales']) ? implode(', ', $b['opcionales']) : null,
    ];
  }

  private function descripcionArticulo(string $codigo): ?string
  {
    if ($codigo === '') {
      return null;
    }
    if (!array_key_exists($codigo, $this->descripcionArticulos)) {
      $st = $this->pdo->prepare('SELECT RTRIM(Descripcion) FROM Articulos WHERE RTRIM(Codigo) = :c');
      $st->execute(['c' => $codigo]);
      $d = $st->fetchColumn();
      $this->descripcionArticulos[$codigo] = $d === false ? null : trim((string) $d);
    }

    return $this->descripcionArticulos[$codigo];
  }

  /** @return list<string> */
  private function instrucciones(): array
  {
    $teclas = TpvTecladoService::tablaTeclasBoton();
    $tabla = [];
    foreach ($teclas as $i => $t) {
      $tabla[] = 'posición ' . ($i + 1) . ' = tecla ' . str_pad((string) $t, 3, '0', STR_PAD_LEFT);
    }

    return [
      'TECLADO TÁCTIL EN EXCEL',
      '',
      'Hoja «Teclas»: cada fila es una tecla. Cambie lo que necesite, guarde el libro e impórtelo desde Utilidades > Teclado en Excel.',
      'Las columnas con cabecera gris (Descripción del valor, Tecla, Abre el nivel, Obligatorios, Opcionales) son solo informativas: se ignoran al importar.',
      '',
      'COLUMNAS',
      'Teclado: código del teclado (hoja «Teclados»). Si escribe un código nuevo con su nombre en «Teclados», se crea.',
      'Nivel: pantalla del teclado. 000 son los 8 grupos de la izquierda. 001 a 008 son los botones de cada grupo (el grupo 1 abre el 001).',
      '   Un grupo dentro de otra pantalla abre el nivel de esa pantalla seguido de su tecla de 3 cifras (por ejemplo el grupo de la tecla 301 en el nivel 001 abre el 001301).',
      '   La columna «Abre el nivel» de cada grupo lo dice. Se admiten hasta 3 niveles (9 cifras). Escriba el nivel como texto para conservar los ceros (001).',
      'Posición: 1 a 8 en el nivel 000 y 1 a 14 en el resto (de arriba abajo y de izquierda a derecha en las dos columnas).',
      'Tipo: Artículo, Texto, Grupo, Familia, Subfamilia o Borrar.',
      '   Artículo: Valor = código del artículo. «Pedir precio» = SI para que la caja pida el precio al venderlo.',
      '   Texto: Valor = la línea de texto (máx. 18 caracteres) que se añade al ticket.',
      '   Grupo: abre otra pantalla de botones. Necesita al menos una etiqueta o una imagen. Sus botones son las filas cuyo Nivel es el que abre.',
      '   Familia: Valor = código de familia. Al pulsarla salen primero las subfamilias y dentro sus productos (si tiene una sola subfamilia, salen directamente los productos), por orden alfabético.',
      '   Subfamilia: Valor = código de subfamilia. Al pulsarla salen sus productos por orden alfabético.',
      '   Los productos de las teclas de familia y subfamilia se actualizan solos cuando cambia el catálogo; no hay que volver a importar.',
      '   Borrar: elimina la tecla. Si es un grupo, también elimina los botones que abría.',
      'Etiqueta 1, 2 y 3: texto del botón (máx. 12 caracteres cada una). Si las deja vacías se usa el código o el nombre de lo asignado.',
      'Imagen: ruta de la imagen en el equipo de la caja (opcional). Color fondo y Color texto: formato #RRGGBB (opcional).',
      '',
      'NORMAS',
      'Cada fila crea la tecla si no existe o la modifica si ya existe. Lo que no aparezca en el libro no se toca.',
      'Si hay algún error no se guarda nada. Use «Simular» para ver el informe antes de aplicar.',
      'Los complementos (pantallas O y P de platos con opciones) no se importan desde este libro.',
      '',
      'POSICIONES Y TECLAS DE LAS PANTALLAS DE BOTONES',
      implode('; ', array_slice($tabla, 0, 7)),
      implode('; ', array_slice($tabla, 7)),
    ];
  }

  /* ------------------------------------------------------------------ importación */

  /**
   * @param callable(string, string): bool $puede Permiso del usuario (módulo, acción).
   * @return array<string, mixed>
   */
  public function importar(string $ruta, bool $simular, callable $puede): array
  {
    if (!$puede('tpv', 'editar')) {
      throw new \InvalidArgumentException('No tiene permiso para modificar el teclado');
    }

    $libro = (new XlsxReader())->leer($ruta);
    $porNombre = [];
    foreach ($libro as $nombre => $filas) {
      $porNombre[self::normalizar($nombre)] = $filas;
    }
    $teclas = $porNombre[self::normalizar(self::HOJA_TECLAS)] ?? null;
    $teclados = $porNombre[self::normalizar(self::HOJA_TECLADOS)] ?? null;
    if ($teclas === null && $teclados === null) {
      throw new \InvalidArgumentException(
        'El libro no tiene ninguna hoja reconocida. Use las hojas «' . self::HOJA_TECLAS . '» y «' . self::HOJA_TECLADOS . '»'
      );
    }

    $hojas = [];
    $errores = 0;
    $aplicar = false;
    $this->pdo->beginTransaction();
    try {
      $resTeclados = $this->importarTeclados($teclados);
      $resTeclas = $this->importarTeclas($teclas);
      foreach ([$resTeclados, $resTeclas] as $r) {
        $errores += $r['errores'];
        $hojas[] = $r;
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

    return ['simulado' => $simular, 'aplicado' => $aplicar, 'errores' => $errores, 'hojas' => $hojas];
  }

  /** @return array<string, mixed> */
  private function resultadoVacio(string $entidad, string $hoja, bool $presente): array
  {
    return [
      'entidad' => $entidad, 'hoja' => $hoja, 'presente' => $presente, 'filas' => 0,
      'creados' => 0, 'actualizados' => 0, 'borrados' => 0, 'errores' => 0, 'detalle' => [],
    ];
  }

  /**
   * @param array<string, mixed> $res
   */
  private function anotarError(array &$res, ?int $fila, string $codigo, string $mensaje): void
  {
    $res['errores']++;
    if (count($res['detalle']) < self::MAX_ERRORES_DETALLE) {
      $res['detalle'][] = ['fila' => $fila, 'codigo' => $codigo, 'mensaje' => $mensaje];
    }
  }

  /**
   * @param list<array<int, string>>|null $filas
   * @return array<string, mixed>
   */
  private function importarTeclados(?array $filas): array
  {
    $res = $this->resultadoVacio('teclados', self::HOJA_TECLADOS, $filas !== null);
    if ($filas === null || $filas === []) {
      return $res;
    }

    $cabecera = array_shift($filas);
    $indice = $this->indiceCabecera($cabecera);
    $cCodigo = $indice['codigo'] ?? null;
    $cNombre = $indice['nombre'] ?? null;
    if ($cCodigo === null) {
      $this->anotarError($res, null, '', 'Falta la columna «Código» en la primera fila de la hoja «' . self::HOJA_TECLADOS . '»');

      return $res;
    }

    $vistos = [];
    foreach ($filas as $fila) {
      $res['filas']++;
      $nroFila = (int) ($fila[-1] ?? 0);
      $codigo = self::codigoTeclado($fila[$cCodigo] ?? '');
      if ($codigo === '') {
        $this->anotarError($res, $nroFila, '', 'Falta el código del teclado');
        continue;
      }
      if (mb_strlen($codigo) > 3) {
        $this->anotarError($res, $nroFila, $codigo, 'El código del teclado tiene como máximo 3 caracteres');
        continue;
      }
      if (isset($vistos[$codigo])) {
        $this->anotarError($res, $nroFila, $codigo, 'Teclado repetido en la hoja (fila ' . $vistos[$codigo] . ')');
        continue;
      }
      $vistos[$codigo] = $nroFila;
      $nombre = $cNombre !== null ? trim($fila[$cNombre] ?? '') : '';
      if (mb_strlen($nombre) > 25) {
        $this->anotarError($res, $nroFila, $codigo, 'El nombre del teclado tiene como máximo 25 caracteres');
        continue;
      }

      try {
        if ($this->existeTeclado($codigo)) {
          if ($nombre !== '') {
            $this->pdo->prepare('UPDATE DefPlusC SET H_NOMBRE = :n WHERE RTRIM(H_GENERAL) = :g')
              ->execute(['n' => $nombre, 'g' => $codigo]);
          }
          $res['actualizados']++;
        } else {
          $this->pdo->prepare('INSERT INTO DefPlusC (H_GENERAL, H_NOMBRE, Centro) VALUES (:g, :n, 0)')
            ->execute(['g' => $codigo, 'n' => $nombre !== '' ? $nombre : 'Teclado ' . $codigo]);
          $res['creados']++;
        }
      } catch (\Throwable $e) {
        $this->anotarError($res, $nroFila, $codigo, $e->getMessage());
      }
    }

    return $res;
  }

  /**
   * @param list<array<int, string>>|null $filas
   * @return array<string, mixed>
   */
  private function importarTeclas(?array $filas): array
  {
    $res = $this->resultadoVacio('teclas', self::HOJA_TECLAS, $filas !== null);
    if ($filas === null || $filas === []) {
      return $res;
    }

    $cabecera = array_shift($filas);
    $i = $this->indiceCabecera($cabecera);
    foreach (['teclado' => 'Teclado', 'nivel' => 'Nivel', 'posicion' => 'Posición', 'tipo' => 'Tipo'] as $clave => $nombre) {
      if (!isset($i[$clave])) {
        $this->anotarError($res, null, '', 'Falta la columna «' . $nombre . '» en la primera fila de la hoja «' . self::HOJA_TECLAS . '»');

        return $res;
      }
    }
    $celda = static fn (array $fila, string $clave): string => isset($i[$clave]) ? trim($fila[$i[$clave]] ?? '') : '';

    /** @var list<array<string, mixed>> $operaciones */
    $operaciones = [];
    $vistos = [];
    foreach ($filas as $fila) {
      $res['filas']++;
      $nroFila = (int) ($fila[-1] ?? 0);
      $general = self::codigoTeclado($celda($fila, 'teclado'));
      $nivelTexto = $celda($fila, 'nivel');
      $nivel = self::normalizarNivel($nivelTexto);
      $etiqueta = ($general !== '' ? $general : '?') . '/' . ($nivel !== '' ? $nivel : '?') . '/' . ($celda($fila, 'posicion') !== '' ? $celda($fila, 'posicion') : '?');
      $error = function (string $m) use (&$res, $nroFila, $etiqueta): void {
        $this->anotarError($res, $nroFila, $etiqueta, $m);
      };

      if ($general === '') {
        $error('Falta el teclado');
        continue;
      }
      if ($nivel === '') {
        $error('Falta el nivel');
        continue;
      }
      $posTexto = $celda($fila, 'posicion');
      if ($posTexto === '' || !is_numeric($posTexto) || (float) $posTexto != (int) round((float) $posTexto)) {
        $error('La posición debe ser un número entero (valor: ' . $posTexto . ')');
        continue;
      }
      $posicion = (int) round((float) $posTexto) - 1;

      $tipo = self::tipoDeTexto($celda($fila, 'tipo'));
      if ($tipo === null) {
        $error('El tipo debe ser Artículo, Texto, Grupo, Familia, Subfamilia o Borrar (valor: ' . $celda($fila, 'tipo') . ')');
        continue;
      }
      $clave = $general . '|' . $nivel . '|' . $posicion;
      if (isset($vistos[$clave])) {
        $error('La misma tecla ya aparece en la fila ' . $vistos[$clave]);
        continue;
      }
      $vistos[$clave] = $nroFila;

      $valor = $celda($fila, 'valor');
      $data = ['tipo' => $tipo];
      if ($tipo !== self::TIPO_BORRAR) {
        if ($nivel === '000' && $tipo !== self::TIPO_GRUPO) {
          $error('En el nivel 000 solo se pueden definir grupos');
          continue;
        }
        if (in_array($tipo, [self::TIPO_ARTICULO, self::TIPO_TEXTO, self::TIPO_FAMILIA, self::TIPO_SUBFAMILIA], true) && $valor === '') {
          $error('Falta el valor (' . mb_strtolower($tipo) . ')');
          continue;
        }
        if (mb_strlen($valor) > 18) {
          $error('El valor tiene como máximo 18 caracteres');
          continue;
        }
        foreach ([1, 2, 3] as $n) {
          $e = $celda($fila, 'etiqueta' . $n);
          if (mb_strlen($e) > 12) {
            $error('La etiqueta ' . $n . ' tiene como máximo 12 caracteres (valor: ' . $e . ')');
            continue 2;
          }
          $data['etiqueta' . $n] = $e;
        }
        $icono = $celda($fila, 'imagen');
        if (mb_strlen($icono) > 100) {
          $error('La ruta de la imagen tiene como máximo 100 caracteres');
          continue;
        }
        $data['icono'] = $icono;
        foreach (['colorfondo' => 'colorFondo', 'colortexto' => 'colorTexto'] as $col => $campo) {
          $c = $celda($fila, $col);
          if ($c !== '') {
            $c = '#' . ltrim(strtolower($c), '#');
            if (!preg_match('/^#[0-9a-f]{6}$/', $c)) {
              $error('El color debe tener el formato #RRGGBB (valor: ' . $celda($fila, $col) . ')');
              continue 2;
            }
            $data[$campo] = $c;
          }
        }
        switch ($tipo) {
          case self::TIPO_ARTICULO:
            $data['tipo'] = 'articulo';
            $data['articulo'] = $valor;
            $precio = mb_strtolower($celda($fila, 'pedirprecio'));
            if (!in_array($precio, ['', 'si', 'sí', 's', '1', 'true', 'no', 'n', '0', 'false'], true)) {
              $error('«Pedir precio» debe ser SI o NO (valor: ' . $celda($fila, 'pedirprecio') . ')');
              continue 2;
            }
            $data['pedirPrecio'] = in_array($precio, ['si', 'sí', 's', '1', 'true'], true);
            break;
          case self::TIPO_TEXTO:
            $data['tipo'] = 'texto';
            $data['texto'] = $valor;
            break;
          case self::TIPO_FAMILIA:
            $data['tipo'] = 'familia';
            $data['familia'] = $valor;
            break;
          case self::TIPO_SUBFAMILIA:
            $data['tipo'] = 'subfamilia';
            $data['subfamilia'] = $valor;
            break;
          default:
            $data['tipo'] = 'grupo';
        }
      }

      $operaciones[] = [
        'fila' => $nroFila, 'etiqueta' => $etiqueta, 'general' => $general, 'nivel' => $nivel,
        'posicion' => $posicion, 'tipo' => $tipo, 'data' => $data,
      ];
    }

    // Primero se borra y después se crea de arriba abajo, para que un grupo nuevo exista antes que sus botones.
    usort($operaciones, static function (array $a, array $b): int {
      $borrarA = $a['tipo'] === self::TIPO_BORRAR ? 0 : 1;
      $borrarB = $b['tipo'] === self::TIPO_BORRAR ? 0 : 1;

      return [$borrarA, $a['general'], strlen($a['nivel']), $a['nivel'], $a['posicion'], $a['fila']]
        <=> [$borrarB, $b['general'], strlen($b['nivel']), $b['nivel'], $b['posicion'], $b['fila']];
    });

    $teclados = [];
    foreach ($operaciones as $op) {
      $error = function (string $m) use (&$res, $op): void {
        $this->anotarError($res, $op['fila'], $op['etiqueta'], $m);
      };
      try {
        $teclados[$op['general']] ??= $this->existeTeclado($op['general']);
        if (!$teclados[$op['general']]) {
          $error('El teclado «' . $op['general'] . '» no existe (añádalo en la hoja «' . self::HOJA_TECLADOS . '»)');
          continue;
        }
        $problema = $this->teclado->problemaUbicacion($op['general'], $op['nivel'], $op['posicion']);
        if ($problema !== null) {
          $error($problema);
          continue;
        }
        $existe = $this->teclado->existeTecla($op['general'], $op['nivel'], $op['posicion']);

        if ($op['tipo'] === self::TIPO_BORRAR) {
          if ($existe) {
            $this->teclado->borrarBoton($op['general'], $op['nivel'], $op['posicion']);
            $res['borrados']++;
          }
          continue;
        }
        if ($op['data']['tipo'] === 'articulo' && !$this->existeArticulo((string) $op['data']['articulo'])) {
          $error('El artículo «' . $op['data']['articulo'] . '» no existe');
          continue;
        }

        $this->teclado->guardarBoton($op['general'], $op['nivel'], $op['posicion'], $op['data']);
        $existe ? $res['actualizados']++ : $res['creados']++;
      } catch (\InvalidArgumentException $e) {
        $error($e->getMessage());
      } catch (\PDOException $e) {
        $m = $e->getMessage();
        $pos = strrpos($m, ': ');
        $error('Error de base de datos: ' . mb_substr($pos !== false ? substr($m, $pos + 2) : $m, 0, 200));
      } catch (\Throwable $e) {
        $error($e->getMessage());
      }
    }

    return $res;
  }

  /* ------------------------------------------------------------------ utilidades */

  private function existeTeclado(string $codigo): bool
  {
    $st = $this->pdo->prepare('SELECT 1 FROM DefPlusC WHERE RTRIM(H_GENERAL) = :g');
    $st->execute(['g' => $codigo]);

    return $st->fetchColumn() !== false;
  }

  private function existeArticulo(string $codigo): bool
  {
    $st = $this->pdo->prepare('SELECT 1 FROM Articulos WHERE RTRIM(Codigo) = :c');
    $st->execute(['c' => $codigo]);

    return $st->fetchColumn() !== false;
  }

  /**
   * @param array<int, string> $cabecera
   * @return array<string, int> Cabecera normalizada => columna.
   */
  private function indiceCabecera(array $cabecera): array
  {
    $indice = [];
    foreach ($cabecera as $c => $texto) {
      if ($c >= 0) {
        $indice[self::normalizar($texto)] ??= (int) $c;
      }
    }

    return $indice;
  }

  /** Excel convierte «001» en 1 si la celda no es de texto: se devuelve a 3 cifras. */
  private static function codigoTeclado(string $texto): string
  {
    $t = trim($texto);

    return preg_match('/^\d{1,2}$/', $t) === 1 ? str_pad($t, 3, '0', STR_PAD_LEFT) : $t;
  }

  /** Los niveles numéricos se completan a múltiplos de 3 cifras (1 → 001, 1301 → 001301). */
  private static function normalizarNivel(string $texto): string
  {
    $t = trim($texto);
    if (preg_match('/^\d+$/', $t) !== 1) {
      return $t;
    }
    $largo = (int) (ceil(strlen($t) / 3) * 3);

    return str_pad($t, $largo, '0', STR_PAD_LEFT);
  }

  private static function tipoDeTexto(string $texto): ?string
  {
    return match (self::normalizar($texto)) {
      'articulo', 'plu' => self::TIPO_ARTICULO,
      'texto' => self::TIPO_TEXTO,
      'grupo' => self::TIPO_GRUPO,
      'familia' => self::TIPO_FAMILIA,
      'subfamilia' => self::TIPO_SUBFAMILIA,
      'borrar', 'eliminar', 'borrado' => self::TIPO_BORRAR,
      default => null,
    };
  }

  /** Para comparar cabeceras y nombres de hoja: sin acentos, mayúsculas ni signos. */
  private static function normalizar(string $texto): string
  {
    $t = mb_strtolower(trim($texto));
    $t = strtr($t, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n', 'à' => 'a', 'è' => 'e', 'ò' => 'o', 'ç' => 'c']);

    return preg_replace('/[^a-z0-9]/', '', $t) ?? $t;
  }
}
