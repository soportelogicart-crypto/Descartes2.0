<?php

declare(strict_types=1);

namespace Descartes\Api\Services\Tpv;

use PDO;

/**
 * Teclado táctil legacy DefPlus, tal como lo pinta frmVenta (Venta genérica / Garden).
 *
 * - Nivel `000`: 8 botones de grupo (columna izquierda). Pulsar el grupo i abre el nivel `00(i+1)`.
 * - Resto de niveles: 14 botones en 2 columnas x 7 filas.
 * - `H_TECLA` no es fila/columna: legacy usa dos tablas fijas (cal_posniv / cal_posplu).
 * - Un botón de grupo (M/F) abre el nivel = nivel actual + código de tecla (3 cifras).
 * - Las pantallas de complementos (`O###` obligatorias, `P###` opcionales) viven siempre en la plantilla 001.
 */
final class TpvTecladoService
{
  /** cal_posniv: posición 0..7 del grupo -> H_TECLA. */
  private const TECLAS_GRUPO = [275, 278, 315, 318, 355, 358, 395, 398];

  /** cal_posplu: posición 0..13 del botón -> H_TECLA. */
  private const TECLAS_BOTON = [301, 303, 305, 307, 309, 311, 313, 381, 383, 385, 387, 389, 391, 393];

  private const NIVEL_GRUPOS = '000';
  private const PLANTILLA_COMPLEMENTOS = '001';
  private const LONGITUD_NIVEL = 9;

  /** H_VALOR2 legacy: artículo / línea de texto. */
  private const VALOR2_ARTICULO = 32;
  private const VALOR2_TEXTO = 235;

  /**
   * H_VALOR2 propio de esta API: la tecla muestra el contenido de una familia / subfamilia.
   * H_VALOR1 guarda el código. Los productos no se guardan: se calculan al abrir el nivel.
   */
  public const VALOR2_FAMILIA = 236;
  public const VALOR2_SUBFAMILIA = 237;

  /** Niveles automáticos: «F:código» (familia) y «S:código» (subfamilia), con «@n» para la página n. */
  private const PATRON_NIVEL_AUTO = '/^([FS]):([^@]+)(?:@(\d+))?$/';

  /** Niveles de teclas guardados: 000, o grupos de 3 en 3 cifras hasta 9 (las pantallas O/P son otra cosa). */
  private const PATRON_NIVEL_FISICO = '/^\d{3}(\d{3}){0,2}$/';

  /** Productos por página en un nivel automático; las dos últimas casillas son «anterior» y «siguiente». */
  private const POR_PAGINA = 12;

  /** Color de sistema "cara de botón" que guarda el editor legacy cuando no se elige color. */
  private const COLOR_SISTEMA_BOTON = -2147483633;

  private PDO $pdo;

  public function __construct(PDO $pdo)
  {
    $this->pdo = $pdo;
  }

  /**
   * Catálogo de plantillas táctiles (DefPlusC).
   *
   * @return list<array{codigo: string, nombre: string|null}>
   */
  public function listarPlantillas(): array
  {
    $st = $this->pdo->query(
      'SELECT RTRIM(H_GENERAL) AS codigo, RTRIM(H_NOMBRE) AS nombre
       FROM DefPlusC
       ORDER BY H_GENERAL'
    );
    if ($st === false) {
      return [];
    }
    $items = [];
    while ($row = $st->fetch(PDO::FETCH_ASSOC)) {
      $codigo = trim((string) ($row['codigo'] ?? ''));
      if ($codigo === '') {
        continue;
      }
      $nombre = $this->trimOrNull($row['nombre'] ?? null);
      $items[] = ['codigo' => $codigo, 'nombre' => $nombre];
    }

    return $items;
  }

  /**
   * Crea la cabecera de un teclado táctil (DefPlusC), sin botones. Sin código usa el primer
   * código libre de 3 cifras (001, 002...), de modo que la plantilla 001 de complementos
   * se crea siempre antes que las demás.
   *
   * @return array{codigo: string, nombre: string}
   */
  public function crearPlantilla(?string $codigo = null, ?string $nombre = null): array
  {
    $existentes = [];
    foreach ($this->listarPlantillas() as $plantilla) {
      $existentes[$plantilla['codigo']] = true;
    }

    $codigo = trim((string) $codigo);
    if ($codigo === '') {
      for ($n = 1; $n <= 999; $n++) {
        $candidato = str_pad((string) $n, 3, '0', STR_PAD_LEFT);
        if (!isset($existentes[$candidato])) {
          $codigo = $candidato;
          break;
        }
      }
      if ($codigo === '') {
        throw new \RuntimeException('No quedan códigos de teclado libres', 409);
      }
    } elseif (!preg_match('/^\d{3}$/', $codigo)) {
      throw new \InvalidArgumentException('El código del teclado debe tener 3 cifras');
    } elseif (isset($existentes[$codigo])) {
      throw new \RuntimeException("Ya existe el teclado {$codigo}", 409);
    }

    $nombre = mb_substr(trim((string) $nombre), 0, 25);
    if ($nombre === '') {
      $nombre = 'Teclado ' . $codigo;
    }

    $this->pdo->prepare('INSERT INTO DefPlusC (H_GENERAL, H_NOMBRE) VALUES (:g, :n)')
      ->execute(['g' => $codigo, 'n' => $nombre]);

    return ['codigo' => $codigo, 'nombre' => $nombre];
  }

  /** Indica si ya existe la cabecera de un teclado táctil (DefPlusC). */
  public function existePlantilla(string $codigo): bool
  {
    $st = $this->pdo->prepare('SELECT 1 FROM DefPlusC WHERE RTRIM(H_GENERAL) = :g');
    $st->execute(['g' => trim($codigo)]);
    return (bool) $st->fetchColumn();
  }

  /** Indica si la posición de un nivel ya tiene botón (la importación no lo sobrescribe). */
  public function posicionOcupada(string $general, string $nivel, int $posicion): bool
  {
    $tecla = $this->teclaDePosicion(trim($nivel), $posicion);
    return $this->fila(trim($general), trim($nivel), $tecla) !== null;
  }

  /**
   * Grupos (nivel 000) y botones del nivel pedido.
   *
   * @return array<string, mixed>|null
   */
  public function obtenerNivel(string $general, string $nivel): ?array
  {
    $general = trim($general);
    $nivel = trim($nivel);
    if ($general === '' || $nivel === '') {
      throw new \InvalidArgumentException('Teclado y nivel son obligatorios');
    }

    $stCab = $this->pdo->prepare('SELECT H_NOMBRE FROM DefPlusC WHERE RTRIM(H_GENERAL) = :g');
    $stCab->execute(['g' => $general]);
    $cab = $stCab->fetch(PDO::FETCH_ASSOC);
    if (!$cab) {
      return null;
    }

    if (preg_match(self::PATRON_NIVEL_AUTO, $nivel, $auto) === 1) {
      return $this->nivelAutomatico($general, $this->trimOrNull($cab['H_NOMBRE'] ?? null), $auto[1], trim($auto[2]), (int) ($auto[3] ?? 1));
    }

    $grupos = $this->gruposRaiz($general);

    $generalBotones = $this->esComplemento($nivel) ? self::PLANTILLA_COMPLEMENTOS : $general;
    $botones = [];
    foreach ($this->filas($generalBotones, $nivel) as $row) {
      $posicion = array_search((int) $row['H_TECLA'], self::TECLAS_BOTON, true);
      if ($posicion === false) {
        continue;
      }
      $botones[] = $this->mapBoton($row, (int) $posicion, $nivel);
    }

    return [
      'general' => $general,
      'nivel' => $nivel,
      'nombre' => $this->trimOrNull($cab['H_NOMBRE'] ?? null),
      'grupos' => $grupos,
      'botones' => $botones,
      'puedeTenerGrupos' => strlen($nivel) + 3 <= self::LONGITUD_NIVEL && !$this->esComplemento($nivel),
      'automatico' => false,
    ];
  }

  /**
   * Los grupos de la columna izquierda (nivel 000), que se ven en todas las pantallas.
   *
   * @return list<array<string, mixed>>
   */
  private function gruposRaiz(string $general): array
  {
    $grupos = [];
    foreach ($this->filas($general, self::NIVEL_GRUPOS) as $row) {
      $posicion = array_search((int) $row['H_TECLA'], self::TECLAS_GRUPO, true);
      if ($posicion === false) {
        continue;
      }
      $grupos[] = $this->mapGrupo($row, (int) $posicion);
    }

    return $grupos;
  }

  /**
   * Nivel cuyo contenido sale de la tabla de artículos (tecla de familia o subfamilia).
   *
   * Familia: sus subfamilias (por nombre) y después los productos sin subfamilia. Si la familia tiene
   * una sola subfamilia, salen directamente los productos. Al añadir otra subfamilia vuelven a salir
   * las subfamilias. Subfamilia: sus productos por nombre.
   * Los productos dados de baja no salen. Si hay más de 14 elementos se pagina.
   *
   * @return array<string, mixed>
   */
  private function nivelAutomatico(string $general, ?string $nombreTeclado, string $tipo, string $codigo, int $pagina): array
  {
    $elementos = [];
    $titulo = $codigo;
    if ($tipo === 'F') {
      $titulo = $this->descripcionFamilia($codigo) ?? $codigo;
      $productos = $this->productosActivos('RTRIM(a.Familia) = :c', $codigo);
      // Un código de subfamilia que no existe en la familia (vacío, 0, huérfano) cuenta como «sin subfamilia».
      $nombres = $this->descripcionesSubfamilias($codigo);
      foreach ($productos as $i => $p) {
        if (!isset($nombres[$p['subfamilia']])) {
          $productos[$i]['subfamilia'] = '';
        }
      }
      // Cuenta las subfamilias de la familia, no solo las que hoy tienen producto: si mañana
      // se da de alta otra, la tecla pasa a mostrar subfamilias.
      if (count($nombres) <= 1) {
        $elementos = array_map(fn (array $p): array => ['clase' => 'articulo', 'p' => $p], $productos);
      } else {
        $subs = [];
        foreach ($nombres as $codigoSub => $nombreSub) {
          $subs[] = ['codigo' => (string) $codigoSub, 'nombre' => $nombreSub !== '' ? $nombreSub : (string) $codigoSub];
        }
        usort($subs, static fn (array $a, array $b): int => strcasecmp($a['nombre'], $b['nombre']) ?: strcmp($a['codigo'], $b['codigo']));
        foreach ($subs as $s) {
          $elementos[] = ['clase' => 'subfamilia', 's' => $s];
        }
        foreach ($productos as $p) {
          if ($p['subfamilia'] === '') {
            $elementos[] = ['clase' => 'articulo', 'p' => $p];
          }
        }
      }
    } else {
      $titulo = $this->descripcionSubfamilia($codigo) ?? $codigo;
      foreach ($this->productosActivos('RTRIM(a.Subfamilia) = :c', $codigo) as $p) {
        $elementos[] = ['clase' => 'articulo', 'p' => $p];
      }
    }

    $base = $tipo . ':' . $codigo;
    $total = count($elementos);
    $capacidad = count(self::TECLAS_BOTON);
    $paginas = $total <= $capacidad ? 1 : (int) ceil($total / self::POR_PAGINA);
    $pagina = max(1, min($pagina, $paginas));
    $visibles = $paginas === 1
      ? $elementos
      : array_slice($elementos, ($pagina - 1) * self::POR_PAGINA, self::POR_PAGINA);

    $familiaDelNivel = $tipo === 'F' ? $codigo : $this->familiaDeSubfamilia($codigo);
    $estilosProducto = [];
    $botones = [];
    foreach ($visibles as $i => $e) {
      if ($e['clase'] === 'subfamilia') {
        $botones[] = $this->botonVirtual(
          $i,
          'grupoVuelta',
          $e['s']['nombre'],
          'S:' . $e['s']['codigo'],
          $this->estiloAsignado($general, self::VALOR2_SUBFAMILIA, $e['s']['codigo'])
        );
      } else {
        $botones[] = $this->botonVirtual($i, 'articulo', $e['p']['descripcion'] !== '' ? $e['p']['descripcion'] : $e['p']['codigo'], null, [
          'articulo' => $e['p']['codigo'],
          'icono' => $e['p']['imagen'] !== '' ? $e['p']['imagen'] : null,
        ] + $this->estiloProducto($general, $familiaDelNivel, $e['p']['subfamilia'], $estilosProducto));
      }
    }
    if ($paginas > 1) {
      if ($pagina > 1) {
        $botones[] = $this->botonVirtual(12, 'pagina', '◀ Anterior', $base . '@' . ($pagina - 1), [], ($pagina - 1) . '/' . $paginas);
      }
      if ($pagina < $paginas) {
        $botones[] = $this->botonVirtual(13, 'pagina', 'Siguiente ▶', $base . '@' . ($pagina + 1), [], ($pagina + 1) . '/' . $paginas);
      }
    }

    return [
      'general' => $general,
      'nivel' => $pagina > 1 ? $base . '@' . $pagina : $base,
      'nombre' => $titulo,
      'grupos' => $this->gruposRaiz($general),
      'botones' => $botones,
      'puedeTenerGrupos' => false,
      'automatico' => true,
      'pagina' => $pagina,
      'paginas' => $paginas,
    ];
  }

  /**
   * @param array<string, mixed> $extra
   * @return array<string, mixed>
   */
  private function botonVirtual(int $posicion, string $tipo, string $etiqueta1, ?string $nivelDestino, array $extra = [], ?string $etiqueta2 = null): array
  {
    return $extra + [
      'posicion' => $posicion,
      'tecla' => self::TECLAS_BOTON[$posicion],
      'etiqueta1' => $etiqueta1,
      'etiqueta2' => $etiqueta2,
      'etiqueta3' => null,
      'colorFondo' => null,
      'colorTexto' => null,
      'icono' => null,
      'tipo' => $tipo,
      'articulo' => null,
      'texto' => null,
      'nivelDestino' => $nivelDestino,
      'pedirPrecio' => false,
      'obligatorios' => [],
      'opcionales' => [],
      'tarifa' => null,
      'visible' => true,
    ];
  }

  /**
   * Productos activos que cumplen la condición, por nombre.
   *
   * @return list<array{codigo: string, descripcion: string, subfamilia: string, imagen: string}>
   */
  private function productosActivos(string $condicion, string $codigo): array
  {
    $st = $this->pdo->prepare(
      "SELECT RTRIM(a.Codigo) AS Codigo, RTRIM(a.Descripcion) AS Descripcion,
              RTRIM(a.Subfamilia) AS Subfamilia, RTRIM(a.Imagen) AS Imagen
       FROM Articulos a
       WHERE {$condicion}
         AND (a.FechaBaja IS NULL OR LTRIM(RTRIM(CAST(a.FechaBaja AS NVARCHAR(30)))) = '')
       ORDER BY a.Descripcion, a.Codigo"
    );
    $st->execute(['c' => $codigo]);
    $out = [];
    while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
      $out[] = [
        'codigo' => trim((string) $r['Codigo']),
        'descripcion' => trim((string) ($r['Descripcion'] ?? '')),
        'subfamilia' => trim((string) ($r['Subfamilia'] ?? '')),
        'imagen' => trim((string) ($r['Imagen'] ?? '')),
      ];
    }
    return $out;
  }

  /**
   * Familias o subfamilias para elegir en la configuración de una tecla (por código o descripción;
   * sin texto devuelve las primeras por nombre).
   *
   * @return list<array{codigo: string, descripcion: string, familiaCodigo: string, familiaDescripcion: string}>
   */
  public function buscarClasificacion(string $tipo, string $texto, int $limite = 30): array
  {
    $tipo = strtolower(trim($tipo));
    if ($tipo !== 'familia' && $tipo !== 'subfamilia') {
      throw new \InvalidArgumentException('El tipo debe ser familia o subfamilia');
    }
    $limite = min(100, max(1, $limite));
    $q = trim($texto);

    if ($tipo === 'familia') {
      $sql = "SELECT TOP {$limite} RTRIM(f.Codigo) AS Codigo, RTRIM(f.Descripcion) AS Descripcion,
                     '' AS FamiliaCodigo, '' AS FamiliaDescripcion
              FROM Familias f
              WHERE (:vacio = 1 OR RTRIM(f.Codigo) LIKE :codigo OR f.Descripcion LIKE :descripcion)
              ORDER BY f.Descripcion, f.Codigo";
    } else {
      $sql = "SELECT TOP {$limite} RTRIM(s.Subfamilia) AS Codigo, RTRIM(s.[Descripción]) AS Descripcion,
                     RTRIM(s.Familia) AS FamiliaCodigo, RTRIM(f.Descripcion) AS FamiliaDescripcion
              FROM Subfamilias s
              LEFT JOIN Familias f ON RTRIM(f.Codigo) = RTRIM(s.Familia)
              WHERE (:vacio = 1 OR RTRIM(s.Subfamilia) LIKE :codigo OR s.[Descripción] LIKE :descripcion)
              ORDER BY s.[Descripción], s.Subfamilia";
    }
    $st = $this->pdo->prepare($sql);
    $st->execute(['vacio' => $q === '' ? 1 : 0, 'codigo' => $q . '%', 'descripcion' => '%' . $q . '%']);
    $out = [];
    while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
      $out[] = [
        'codigo' => trim((string) $r['Codigo']),
        'descripcion' => trim((string) ($r['Descripcion'] ?? '')),
        'familiaCodigo' => trim((string) ($r['FamiliaCodigo'] ?? '')),
        'familiaDescripcion' => trim((string) ($r['FamiliaDescripcion'] ?? '')),
      ];
    }
    return $out;
  }

  public function descripcionFamilia(string $codigo): ?string
  {
    $st = $this->pdo->prepare('SELECT RTRIM(Descripcion) FROM Familias WHERE RTRIM(Codigo) = :c');
    $st->execute(['c' => trim($codigo)]);
    $v = $st->fetchColumn();
    return $v === false ? null : trim((string) $v);
  }

  public function descripcionSubfamilia(string $codigo): ?string
  {
    $st = $this->pdo->prepare('SELECT RTRIM([Descripción]) FROM Subfamilias WHERE RTRIM(Subfamilia) = :c');
    $st->execute(['c' => trim($codigo)]);
    $v = $st->fetchColumn();
    return $v === false ? null : trim((string) $v);
  }

  /** @return array<string, string> código de subfamilia => descripción */
  private function descripcionesSubfamilias(string $familia): array
  {
    $st = $this->pdo->prepare('SELECT RTRIM(Subfamilia) AS C, RTRIM([Descripción]) AS D FROM Subfamilias WHERE RTRIM(Familia) = :f');
    $st->execute(['f' => $familia]);
    $out = [];
    while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
      $out[trim((string) $r['C'])] = trim((string) ($r['D'] ?? ''));
    }
    return $out;
  }

  /**
   * Niveles automáticos que cuelgan de las teclas de familia / subfamilia de un teclado (con todas sus
   * páginas), para el paquete sin conexión.
   *
   * @return list<string>
   */
  public function nivelesAutomaticos(string $general): array
  {
    $st = $this->pdo->prepare(
      'SELECT DISTINCT H_VALOR2 AS V2, RTRIM(H_VALOR1) AS V1 FROM DefPlus
       WHERE RTRIM(H_GENERAL) = :g AND UPPER(RTRIM(H_M_C_MF)) = :c'
    );
    $st->execute(['g' => trim($general), 'c' => 'C']);
    $pendientes = [];
    while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
      $v2 = (int) round((float) ($r['V2'] ?? 0));
      $v1 = trim((string) ($r['V1'] ?? ''));
      if ($v1 !== '' && $v2 === self::VALOR2_FAMILIA) {
        $pendientes[] = 'F:' . $v1;
      } elseif ($v1 !== '' && $v2 === self::VALOR2_SUBFAMILIA) {
        $pendientes[] = 'S:' . $v1;
      }
    }

    $vistos = [];
    while ($pendientes !== []) {
      $nivel = array_shift($pendientes);
      if (isset($vistos[$nivel])) {
        continue;
      }
      $vistos[$nivel] = true;
      $datos = $this->obtenerNivel($general, $nivel);
      foreach ($datos['botones'] ?? [] as $b) {
        $destino = $b['nivelDestino'] ?? null;
        if (is_string($destino) && preg_match(self::PATRON_NIVEL_AUTO, $destino) === 1) {
          $pendientes[] = $destino;
        }
      }
    }

    return array_keys($vistos);
  }

  /**
   * Todas las teclas de un teclado (o de todos) con el mismo formato que `obtenerNivel`, para la
   * exportación a Excel. Se omiten las pantallas de complementos y los niveles que no son de teclas.
   *
   * @return list<array{general: string, nivel: string, boton: array<string, mixed>}>
   */
  public function listarTeclas(?string $general = null): array
  {
    $sql = 'SELECT RTRIM(H_GENERAL) AS H_GENERAL, RTRIM(H_NIVEL) AS H_NIVEL, H_TECLA, H_ETIQUET1, H_ETIQUET2, H_ETIQUET3,
                   H_VALOR1, H_VALOR2, H_COLOR, H_COLLIT, H_ICON, H_TARIFA, H_M_C_MF, H_PRECIO,
                   H_NIVOB, H_NIVOB2, H_NIVOB3, H_NIVOB4, H_NIVOP, H_NIVOP2, H_NIVOP3, H_NIVOP4
            FROM DefPlus';
    $params = [];
    if ($general !== null && trim($general) !== '') {
      $sql .= ' WHERE RTRIM(H_GENERAL) = :g';
      $params['g'] = trim($general);
    }
    $st = $this->pdo->prepare($sql . ' ORDER BY H_GENERAL, H_NIVEL, H_TECLA');
    $st->execute($params);

    $out = [];
    while ($row = $st->fetch(PDO::FETCH_ASSOC)) {
      $nivel = (string) $row['H_NIVEL'];
      if (preg_match(self::PATRON_NIVEL_FISICO, $nivel) !== 1) {
        continue;
      }
      $esRaiz = $nivel === self::NIVEL_GRUPOS;
      $posicion = array_search((int) $row['H_TECLA'], $esRaiz ? self::TECLAS_GRUPO : self::TECLAS_BOTON, true);
      if ($posicion === false) {
        continue;
      }
      $out[] = [
        'general' => (string) $row['H_GENERAL'],
        'nivel' => $nivel,
        'boton' => $esRaiz ? $this->mapGrupo($row, (int) $posicion) : $this->mapBoton($row, (int) $posicion, $nivel),
      ];
    }

    return $out;
  }

  /**
   * Comprueba que una tecla puede definirse donde se pide: nivel con forma válida, posición dentro del
   * nivel y, si la tecla es nueva, que el grupo que abre ese nivel exista.
   *
   * @return string|null Mensaje del problema, o null si es correcto. Posición de 0 a 7 (nivel 000) o 0 a 13.
   */
  public function problemaUbicacion(string $general, string $nivel, int $posicion): ?string
  {
    if (preg_match(self::PATRON_NIVEL_FISICO, $nivel) !== 1) {
      return 'El nivel «' . $nivel . '» no es válido: debe tener 3, 6 o 9 cifras (por ejemplo 001 o 001301)';
    }
    $esRaiz = $nivel === self::NIVEL_GRUPOS;
    $tabla = $esRaiz ? self::TECLAS_GRUPO : self::TECLAS_BOTON;
    if (!isset($tabla[$posicion])) {
      return $esRaiz
        ? 'En el nivel 000 la posición va de 1 a 8'
        : 'La posición va de 1 a ' . count(self::TECLAS_BOTON);
    }
    if ($this->fila($general, $nivel, $tabla[$posicion]) !== null) {
      return null; // La tecla ya existe: se modifica.
    }
    if ($esRaiz) {
      return null; // Los grupos del nivel 000 no cuelgan de nada.
    }

    if (strlen($nivel) === 3) {
      $grupo = (int) $nivel;
      if ($grupo < 1 || $grupo > count(self::TECLAS_GRUPO)) {
        return 'El nivel ' . $nivel . ' no existe: los niveles de primer nivel van del 001 al 008';
      }
      if ($this->fila($general, self::NIVEL_GRUPOS, self::TECLAS_GRUPO[$grupo - 1]) === null) {
        return 'Falta el grupo ' . $grupo . ' en el nivel 000, que es el que abre el nivel ' . $nivel;
      }

      return null;
    }

    $padre = substr($nivel, 0, -3);
    $teclaPadre = (int) substr($nivel, -3);
    $clase = $this->fila($general, $padre, $teclaPadre);
    if ($clase === null || !in_array(strtoupper(trim((string) ($clase['H_M_C_MF'] ?? ''))), ['M', 'F'], true)) {
      return 'No hay ningún grupo en la tecla ' . $teclaPadre . ' del nivel ' . $padre . ' que abra el nivel ' . $nivel;
    }

    return null;
  }

  /** Si ya hay una tecla definida en esa posición del nivel (posición de 0 a 7 en el nivel 000, o de 0 a 13). */
  public function existeTecla(string $general, string $nivel, int $posicion): bool
  {
    return $this->fila(trim($general), trim($nivel), $this->teclaDePosicion(trim($nivel), $posicion)) !== null;
  }

  /**
   * Teclas de botón (posición 0..13 -> código de tecla), para las instrucciones del Excel.
   *
   * @return list<int>
   */
  public static function tablaTeclasBoton(): array
  {
    return self::TECLAS_BOTON;
  }

  /**
   * Crea o reemplaza el botón de una posición. En el nivel 000 la posición es un grupo
   * (0..7) y solo se guardan textos, colores e imagen.
   *
   * @param array<string, mixed> $data
   * @return string|null Nivel que abre el botón cuando es un grupo
   */
  public function guardarBoton(string $general, string $nivel, int $posicion, array $data): ?string
  {
    $general = trim($general);
    $nivel = trim($nivel);
    $this->exigirNivelEditable($nivel);
    $esGrupoRaiz = $nivel === self::NIVEL_GRUPOS;
    $tecla = $this->teclaDePosicion($nivel, $posicion);
    if ($general === '' || $nivel === '' || $this->esComplemento($nivel)) {
      throw new \InvalidArgumentException('Teclado y nivel válidos son obligatorios');
    }

    $etiquetas = [];
    foreach ([1, 2, 3] as $i) {
      $etiquetas[$i] = mb_substr(trim((string) ($data['etiqueta' . $i] ?? '')), 0, 12);
    }
    $icono = trim((string) ($data['icono'] ?? ''));
    if (mb_strlen($icono) > 100) {
      throw new \InvalidArgumentException('La ruta de la imagen no puede superar 100 caracteres');
    }
    $colorFondo = $this->cssAColorOle($data['colorFondo'] ?? null);
    $colorTexto = $this->cssAColorOle($data['colorTexto'] ?? null);

    $actual = $this->fila($general, $nivel, $tecla);

    if ($esGrupoRaiz) {
      $tipoRaiz = strtolower(trim((string) ($data['tipo'] ?? 'grupo')));
      if ($tipoRaiz === 'familia') {
        $codigoAsignado = trim((string) ($data['familia'] ?? ''));
        if ($codigoAsignado === '' || mb_strlen($codigoAsignado) > 18) {
          throw new \InvalidArgumentException('Familia obligatoria');
        }
        $descripcion = $this->descripcionFamilia($codigoAsignado);
        if ($descripcion === null) {
          throw new \InvalidArgumentException('La familia «' . $codigoAsignado . '» no existe');
        }
        if ($etiquetas[1] === '' && $etiquetas[2] === '' && $etiquetas[3] === '' && $icono === '') {
          $etiquetas[1] = mb_substr($descripcion !== '' ? $descripcion : $codigoAsignado, 0, 12);
        }
        $valores = [
          'clase' => 'C',
          'valor1' => $codigoAsignado,
          'valor2' => self::VALOR2_FAMILIA,
          'precio' => ' ',
        ];
        // El contenido se calcula al abrir: una subfamilia enseña productos, varias enseñan subfamilias.
        $destino = 'F:' . $codigoAsignado;
      } else {
        if ($tipoRaiz !== '' && $tipoRaiz !== 'grupo') {
          throw new \InvalidArgumentException('En la columna solo cabe un grupo o una familia');
        }
        if ($etiquetas[1] === '' && $etiquetas[2] === '' && $etiquetas[3] === '' && $icono === '') {
          throw new \InvalidArgumentException('El grupo necesita un texto o una imagen');
        }
        $valores = [
          'clase' => 'M',
          'valor1' => '',
          'valor2' => 0,
          'precio' => ' ',
        ];
        $destino = str_pad((string) ($posicion + 1), 3, '0', STR_PAD_LEFT);
      }
    } else {
      $tipo = strtolower(trim((string) ($data['tipo'] ?? '')));
      $destino = null;
      switch ($tipo) {
        case 'articulo':
          $articulo = trim((string) ($data['articulo'] ?? ''));
          if ($articulo === '' || mb_strlen($articulo) > 18) {
            throw new \InvalidArgumentException('Artículo obligatorio');
          }
          if ($etiquetas[1] === '' && $etiquetas[2] === '' && $etiquetas[3] === '') {
            $etiquetas[1] = mb_substr($articulo, 0, 12);
          }
          $valores = [
            'clase' => 'C',
            'valor1' => $articulo,
            'valor2' => self::VALOR2_ARTICULO,
            'precio' => !empty($data['pedirPrecio']) ? '0' : ' ',
          ];
          break;
        case 'familia':
        case 'subfamilia':
          $esFamilia = $tipo === 'familia';
          $codigoAsignado = trim((string) ($data[$tipo] ?? ''));
          if ($codigoAsignado === '' || mb_strlen($codigoAsignado) > 18) {
            throw new \InvalidArgumentException($esFamilia ? 'Familia obligatoria' : 'Subfamilia obligatoria');
          }
          $descripcion = $esFamilia ? $this->descripcionFamilia($codigoAsignado) : $this->descripcionSubfamilia($codigoAsignado);
          if ($descripcion === null) {
            throw new \InvalidArgumentException(($esFamilia ? 'La familia «' : 'La subfamilia «') . $codigoAsignado . '» no existe');
          }
          if ($etiquetas[1] === '' && $etiquetas[2] === '' && $etiquetas[3] === '') {
            $etiquetas[1] = mb_substr($descripcion !== '' ? $descripcion : $codigoAsignado, 0, 12);
          }
          $valores = [
            'clase' => 'C',
            'valor1' => $codigoAsignado,
            'valor2' => $esFamilia ? self::VALOR2_FAMILIA : self::VALOR2_SUBFAMILIA,
            'precio' => ' ',
          ];
          break;
        case 'texto':
          $texto = trim((string) ($data['texto'] ?? ''));
          if ($texto === '' || mb_strlen($texto) > 18) {
            throw new \InvalidArgumentException('El texto es obligatorio (máximo 18 caracteres)');
          }
          if ($etiquetas[1] === '' && $etiquetas[2] === '' && $etiquetas[3] === '') {
            $etiquetas[1] = mb_substr($texto, 0, 12);
          }
          $valores = [
            'clase' => 'C',
            'valor1' => $texto,
            'valor2' => self::VALOR2_TEXTO,
            'precio' => ' ',
          ];
          break;
        case 'grupo':
          if (strlen($nivel) + 3 > self::LONGITUD_NIVEL) {
            throw new \InvalidArgumentException('No se pueden crear más niveles de grupos dentro de este grupo');
          }
          if ($etiquetas[1] === '' && $etiquetas[2] === '' && $etiquetas[3] === '' && $icono === '') {
            throw new \InvalidArgumentException('El grupo necesita un texto o una imagen');
          }
          $claseActual = strtoupper(trim((string) ($actual['H_M_C_MF'] ?? '')));
          $valores = [
            'clase' => $claseActual === 'M' ? 'M' : 'F',
            'valor1' => '',
            'valor2' => 0,
            'precio' => ' ',
          ];
          $destino = $nivel . str_pad((string) $tecla, 3, '0', STR_PAD_LEFT);
          break;
        default:
          throw new \InvalidArgumentException('El tipo debe ser artículo, grupo, texto, familia o subfamilia');
      }
    }

    $params = [
      'e1' => $etiquetas[1],
      'e2' => $etiquetas[2],
      'e3' => $etiquetas[3],
      'valor1' => $valores['valor1'],
      'valor2' => $valores['valor2'],
      'clase' => $valores['clase'],
      'precio' => $valores['precio'],
      'color' => $colorFondo ?? self::COLOR_SISTEMA_BOTON,
      'collit' => $colorTexto ?? 0,
      'icono' => $icono,
      'g' => $general,
      'n' => $nivel,
      't' => $tecla,
    ];

    if ($actual !== null) {
      $this->pdo->prepare(
        'UPDATE DefPlus
         SET H_ETIQUET1 = :e1, H_ETIQUET2 = :e2, H_ETIQUET3 = :e3,
             H_VALOR1 = :valor1, H_VALOR2 = :valor2, H_M_C_MF = :clase, H_PRECIO = :precio,
             H_COLOR = :color, H_COLLIT = :collit, H_ICON = :icono
         WHERE RTRIM(H_GENERAL) = :g AND RTRIM(H_NIVEL) = :n AND H_TECLA = :t'
      )->execute($params);
      return $destino;
    }

    $this->pdo->prepare(
      "INSERT INTO DefPlus
        (H_GENERAL, H_NIVEL, H_TECLA, H_ANCHO, H_ALTO,
         H_ETIQUET1, H_TAM1, H_ETIQUET2, H_TAM2, H_ETIQUET3, H_TAM3,
         H_VALOR1, H_VALOR2, H_COLOR, H_COLLIT, H_FILL, H_M_C_MF, H_ICON,
         H_NIVOP, H_NIVOB, H_PRECIO, H_PRECIO2, H_NIVOB2, H_NIVOB3, H_NIVOB4,
         H_NIVOP2, H_NIVOP3, H_NIVOP4, H_PLATO, H_COLHYPER)
       VALUES
        (:g, :n, :t, 3, 2,
         :e1, 0, :e2, 0, :e3, 0,
         :valor1, :valor2, :color, :collit, 0, :clase, :icono,
         '', '', :precio, ' ', '', '', '',
         '', '', '', 0, 0)"
    )->execute($params);

    return $destino;
  }

  /**
   * Intercambia dos posiciones de un nivel. Si alguna es un grupo, sus subniveles cambian de
   * prefijo con ella para que el grupo siga abriendo los mismos botones.
   */
  public function intercambiar(string $general, string $nivel, int $origen, int $destino): void
  {
    $general = trim($general);
    $nivel = trim($nivel);
    if ($origen === $destino) {
      return;
    }
    $this->exigirNivelEditable($nivel);
    if ($this->esComplemento($nivel)) {
      throw new \InvalidArgumentException('No se pueden mover botones de complementos');
    }
    $teclaA = $this->teclaDePosicion($nivel, $origen);
    $teclaB = $this->teclaDePosicion($nivel, $destino);
    [$prefijoA, $prefijoB] = $nivel === self::NIVEL_GRUPOS
      ? [str_pad((string) ($origen + 1), 3, '0', STR_PAD_LEFT), str_pad((string) ($destino + 1), 3, '0', STR_PAD_LEFT)]
      : [$nivel . str_pad((string) $teclaA, 3, '0', STR_PAD_LEFT), $nivel . str_pad((string) $teclaB, 3, '0', STR_PAD_LEFT)];

    $this->pdo->beginTransaction();
    try {
      $mover = $this->pdo->prepare(
        'UPDATE DefPlus SET H_TECLA = :nueva
         WHERE RTRIM(H_GENERAL) = :g AND RTRIM(H_NIVEL) = :n AND H_TECLA = :vieja'
      );
      $mover->execute(['nueva' => -1, 'g' => $general, 'n' => $nivel, 'vieja' => $teclaA]);
      $mover->execute(['nueva' => $teclaA, 'g' => $general, 'n' => $nivel, 'vieja' => $teclaB]);
      $mover->execute(['nueva' => $teclaB, 'g' => $general, 'n' => $nivel, 'vieja' => -1]);

      $temporal = 'T' . substr($prefijoA, 1);
      $this->renombrarPrefijo($general, $prefijoA, $temporal);
      $this->renombrarPrefijo($general, $prefijoB, $prefijoA);
      $this->renombrarPrefijo($general, $temporal, $prefijoB);

      $this->pdo->commit();
    } catch (\Throwable $e) {
      if ($this->pdo->inTransaction()) {
        $this->pdo->rollBack();
      }
      throw $e;
    }
  }

  /**
   * Borra el botón. Si es un grupo, borra también los botones que abría.
   */
  public function borrarBoton(string $general, string $nivel, int $posicion): void
  {
    $general = trim($general);
    $nivel = trim($nivel);
    $this->exigirNivelEditable($nivel);
    if ($this->esComplemento($nivel)) {
      throw new \InvalidArgumentException('No se pueden borrar botones de complementos');
    }
    $tecla = $this->teclaDePosicion($nivel, $posicion);
    $actual = $this->fila($general, $nivel, $tecla);
    if ($actual === null) {
      return;
    }

    $prefijo = null;
    if ($nivel === self::NIVEL_GRUPOS) {
      $prefijo = str_pad((string) ($posicion + 1), 3, '0', STR_PAD_LEFT);
    } elseif (in_array(strtoupper(trim((string) ($actual['H_M_C_MF'] ?? ''))), ['M', 'F'], true)) {
      $prefijo = $nivel . str_pad((string) $tecla, 3, '0', STR_PAD_LEFT);
    }

    // Si el llamante ya tiene una transacción abierta (importación desde Excel), se une a ella.
    $propia = !$this->pdo->inTransaction();
    if ($propia) {
      $this->pdo->beginTransaction();
    }
    try {
      $this->pdo->prepare(
        'DELETE FROM DefPlus WHERE RTRIM(H_GENERAL) = :g AND RTRIM(H_NIVEL) = :n AND H_TECLA = :t'
      )->execute(['g' => $general, 'n' => $nivel, 't' => $tecla]);
      if ($prefijo !== null) {
        $largo = strlen($prefijo);
        $this->pdo->prepare(
          "DELETE FROM DefPlus WHERE RTRIM(H_GENERAL) = :g AND LEFT(RTRIM(H_NIVEL), {$largo}) = :p"
        )->execute(['g' => $general, 'p' => $prefijo]);
      }
      if ($propia) {
        $this->pdo->commit();
      }
    } catch (\Throwable $e) {
      if ($propia && $this->pdo->inTransaction()) {
        $this->pdo->rollBack();
      }
      throw $e;
    }
  }

  /** Cuántos botones hay dentro de un grupo (para avisar antes de borrarlo). */
  public function contarSubniveles(string $general, string $nivel, int $posicion): int
  {
    $general = trim($general);
    $nivel = trim($nivel);
    $tecla = $this->teclaDePosicion($nivel, $posicion);
    $prefijo = $nivel === self::NIVEL_GRUPOS
      ? str_pad((string) ($posicion + 1), 3, '0', STR_PAD_LEFT)
      : $nivel . str_pad((string) $tecla, 3, '0', STR_PAD_LEFT);
    $largo = strlen($prefijo);
    $st = $this->pdo->prepare(
      "SELECT COUNT(*) FROM DefPlus WHERE RTRIM(H_GENERAL) = :g AND LEFT(RTRIM(H_NIVEL), {$largo}) = :p"
    );
    $st->execute(['g' => $general, 'p' => $prefijo]);
    return (int) $st->fetchColumn();
  }

  private function renombrarPrefijo(string $general, string $desde, string $hasta): void
  {
    $largo = strlen($desde);
    $inicio = $largo + 1;
    $this->pdo->prepare(
      "UPDATE DefPlus
       SET H_NIVEL = CONCAT(:hasta, SUBSTRING(RTRIM(H_NIVEL), {$inicio}, 9))
       WHERE RTRIM(H_GENERAL) = :g AND LEFT(RTRIM(H_NIVEL), {$largo}) = :desde"
    )->execute([
      'hasta' => $hasta,
      'g' => $general,
      'desde' => $desde,
    ]);
  }

  /** Los niveles de familia / subfamilia se calculan: no se editan, se cambia la tecla que los abre. */
  private function exigirNivelEditable(string $nivel): void
  {
    if (preg_match(self::PATRON_NIVEL_AUTO, $nivel) === 1) {
      throw new \InvalidArgumentException(
        'Este nivel se genera solo con los productos de la familia o subfamilia. Para cambiarlo, edite la tecla que lo abre.'
      );
    }
  }

  private function teclaDePosicion(string $nivel, int $posicion): int
  {
    $tabla = $nivel === self::NIVEL_GRUPOS ? self::TECLAS_GRUPO : self::TECLAS_BOTON;
    if (!isset($tabla[$posicion])) {
      throw new \InvalidArgumentException('Posición de botón no válida');
    }
    return $tabla[$posicion];
  }

  private function esComplemento(string $nivel): bool
  {
    $primera = strtoupper(substr($nivel, 0, 1));
    return $primera === 'O' || $primera === 'P';
  }

  /** @return list<array<string, mixed>> */
  private function filas(string $general, string $nivel): array
  {
    $st = $this->pdo->prepare(
      'SELECT H_TECLA, H_NIVEL, H_ETIQUET1, H_ETIQUET2, H_ETIQUET3, H_VALOR1, H_VALOR2,
              H_COLOR, H_COLLIT, H_ICON, H_TARIFA, H_M_C_MF, H_PRECIO,
              H_NIVOB, H_NIVOB2, H_NIVOB3, H_NIVOB4, H_NIVOP, H_NIVOP2, H_NIVOP3, H_NIVOP4
       FROM DefPlus
       WHERE RTRIM(H_GENERAL) = :g AND RTRIM(H_NIVEL) = :n
       ORDER BY H_TECLA ASC'
    );
    $st->execute(['g' => $general, 'n' => $nivel]);
    return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
  }

  /** @return array<string, mixed>|null */
  private function fila(string $general, string $nivel, int $tecla): ?array
  {
    $st = $this->pdo->prepare(
      'SELECT H_M_C_MF FROM DefPlus
       WHERE RTRIM(H_GENERAL) = :g AND RTRIM(H_NIVEL) = :n AND H_TECLA = :t'
    );
    $st->execute(['g' => $general, 'n' => $nivel, 't' => $tecla]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
  }

  /**
   * @param array<string, mixed> $row
   * @return array<string, mixed>
   */
  private function mapGrupo(array $row, int $posicion): array
  {
    $base = $this->camposComunes($row, $posicion);
    $valor1 = $this->trimOrNull($row['H_VALOR1'] ?? null);
    $valor2 = (int) round((float) ($row['H_VALOR2'] ?? 0));
    $esFamilia = strtoupper(trim((string) ($row['H_M_C_MF'] ?? ''))) === 'C'
      && $valor2 === self::VALOR2_FAMILIA
      && $valor1 !== null;
    $base['tipo'] = 'grupo';
    // Una familia de la columna abre su nivel calculado. Un grupo manual abre su página 00N.
    $base['nivelDestino'] = $esFamilia
      ? 'F:' . $valor1
      : str_pad((string) ($posicion + 1), 3, '0', STR_PAD_LEFT);
    $base['asignacion'] = $esFamilia ? 'familia' : null;
    $base['codigoAsignado'] = $esFamilia ? $valor1 : null;
    // Legacy: un grupo sin texto ni imagen no se muestra.
    $base['visible'] = $base['etiqueta1'] !== null || $base['etiqueta2'] !== null
      || $base['etiqueta3'] !== null || $base['icono'] !== null;
    return $base;
  }

  /**
   * @param array<string, mixed> $row
   * @return array<string, mixed>
   */
  private function mapBoton(array $row, int $posicion, string $nivel): array
  {
    $base = $this->camposComunes($row, $posicion);
    $clase = strtoupper((string) $this->trimOrNull($row['H_M_C_MF'] ?? null));
    $valor1 = $this->trimOrNull($row['H_VALOR1'] ?? null);
    $valor2 = (int) round((float) ($row['H_VALOR2'] ?? 0));

    $tipo = 'vacio';
    $nivelDestino = null;
    $asignacion = null;
    if ($clase === 'C' && $valor1 !== null && ($valor2 === self::VALOR2_FAMILIA || $valor2 === self::VALOR2_SUBFAMILIA)) {
      // Se comporta como un grupo con vuelta: tras vender, el teclado sigue en esa familia.
      $asignacion = $valor2 === self::VALOR2_FAMILIA ? 'familia' : 'subfamilia';
      $tipo = 'grupoVuelta';
      $nivelDestino = ($asignacion === 'familia' ? 'F:' : 'S:') . $valor1;
    } elseif ($clase === 'C' && $valor2 === self::VALOR2_TEXTO) {
      $tipo = 'texto';
    } elseif ($clase === 'C' && $valor1 !== null) {
      $tipo = 'articulo';
    } elseif ($clase === 'M' || $clase === 'F') {
      $tipo = $clase === 'F' ? 'grupoVuelta' : 'grupo';
      $nivelDestino = $nivel . str_pad((string) $base['tecla'], 3, '0', STR_PAD_LEFT);
    }

    $base['tipo'] = $tipo;
    // Familia o subfamilia asignada a la tecla (el tipo sigue siendo «grupoVuelta» para el teclado).
    $base['asignacion'] = $asignacion;
    $base['codigoAsignado'] = $asignacion !== null ? $valor1 : null;
    $base['articulo'] = $tipo === 'articulo' ? $valor1 : null;
    $base['texto'] = $tipo === 'texto' ? $valor1 : null;
    $base['nivelDestino'] = $nivelDestino;
    $base['pedirPrecio'] = trim((string) ($row['H_PRECIO'] ?? '')) === '0';
    $base['obligatorios'] = $this->listaNiveles($row, 'H_NIVOB');
    $base['opcionales'] = $this->listaNiveles($row, 'H_NIVOP');
    $base['tarifa'] = isset($row['H_TARIFA']) && (float) $row['H_TARIFA'] > 0 ? (float) $row['H_TARIFA'] : null;
    $base['visible'] = true;
    return $base;
  }

  /**
   * @param array<string, mixed> $row
   * @return array<string, mixed>
   */
  private function camposComunes(array $row, int $posicion): array
  {
    $fondo = $this->colorOleACss($row['H_COLOR'] ?? null);
    return [
      'posicion' => $posicion,
      'tecla' => (int) $row['H_TECLA'],
      'etiqueta1' => $this->trimOrNull($row['H_ETIQUET1'] ?? null),
      'etiqueta2' => $this->trimOrNull($row['H_ETIQUET2'] ?? null),
      'etiqueta3' => $this->trimOrNull($row['H_ETIQUET3'] ?? null),
      'colorFondo' => $fondo,
      // Con el color de sistema, el texto también es el de sistema.
      'colorTexto' => $fondo === null ? null : $this->colorOleACss($row['H_COLLIT'] ?? null, true),
      'icono' => $this->trimOrNull($row['H_ICON'] ?? null),
    ];
  }

  /**
   * Legacy concatena H_NIVOx..H_NIVOx4, cada uno de 3 caracteres.
   *
   * @param array<string, mixed> $row
   * @return list<string>
   */
  private function listaNiveles(array $row, string $prefijo): array
  {
    $out = [];
    foreach (['', '2', '3', '4'] as $sufijo) {
      $v = trim((string) ($row[$prefijo . $sufijo] ?? ''));
      if ($v !== '') {
        $out[] = $v;
      }
    }
    return $out;
  }

  /**
   * Color OLE de VB (&H00BBGGRR) a hex CSS. Los colores de sistema (valor negativo) y 0
   * en el fondo no tienen equivalente: se devuelven como null.
   */
  /**
   * Color de una tecla ya guardada con esta familia o subfamilia, para las teclas que se calculan.
   *
   * @return array{colorFondo: ?string, colorTexto: ?string}
   */
  private function estiloAsignado(string $general, int $valor2, string $codigo): array
  {
    $st = $this->pdo->prepare(
      'SELECT H_COLOR, H_COLLIT FROM DefPlus
       WHERE RTRIM(H_GENERAL) = :g AND UPPER(RTRIM(H_M_C_MF)) = :c
         AND H_VALOR2 = :v2 AND RTRIM(H_VALOR1) = :v1'
    );
    $st->execute(['g' => $general, 'c' => 'C', 'v2' => $valor2, 'v1' => $codigo]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
      return [];
    }
    $fondo = $this->colorOleACss($row['H_COLOR'] ?? null);
    return [
      'colorFondo' => $fondo,
      'colorTexto' => $fondo === null ? null : $this->colorOleACss($row['H_COLLIT'] ?? null, true),
    ];
  }

  /** Código de la familia a la que pertenece una subfamilia ('' si no existe). */
  private function familiaDeSubfamilia(string $subfamilia): string
  {
    $st = $this->pdo->prepare('SELECT RTRIM(Familia) FROM Subfamilias WHERE RTRIM(Subfamilia) = :c');
    $st->execute(['c' => trim($subfamilia)]);
    $v = $st->fetchColumn();
    return $v === false ? '' : trim((string) $v);
  }

  /**
   * Color de un producto: el de su subfamilia aclarado (o, sin subfamilia coloreada, el de su familia
   * aclarado más), para que familia, subfamilia y producto sean del mismo color en tres graduaciones.
   *
   * @param array<string, array{colorFondo?: string, colorTexto?: string}> $cache
   * @return array{colorFondo?: string, colorTexto?: string}
   */
  private function estiloProducto(string $general, string $familia, string $subfamilia, array &$cache): array
  {
    $clave = $familia . '|' . $subfamilia;
    if (isset($cache[$clave])) {
      return $cache[$clave];
    }
    $base = null;
    $mezcla = 0.6;
    if ($subfamilia !== '') {
      $base = $this->estiloAsignado($general, self::VALOR2_SUBFAMILIA, $subfamilia)['colorFondo'] ?? null;
    }
    if ($base === null && $familia !== '') {
      $base = $this->estiloAsignado($general, self::VALOR2_FAMILIA, $familia)['colorFondo'] ?? null;
      $mezcla = 0.8;
    }
    $estilo = $base === null ? [] : ['colorFondo' => $this->aclarar($base, $mezcla), 'colorTexto' => '#393939'];

    return $cache[$clave] = $estilo;
  }

  /** Mezcla un color #rrggbb con blanco: 0 lo deja igual, 1 lo deja blanco. */
  private function aclarar(string $hex, float $cantidad): string
  {
    $hex = ltrim($hex, '#');
    $out = '#';
    foreach ([0, 2, 4] as $i) {
      $c = hexdec(substr($hex, $i, 2));
      $out .= sprintf('%02x', (int) round($c + (255 - $c) * $cantidad));
    }
    return $out;
  }

  private function colorOleACss($valor, bool $permitirNegro = false): ?string
  {
    if ($valor === null || trim((string) $valor) === '') {
      return null;
    }
    $entero = (int) round((float) $valor);
    if ($entero < 0 || ($entero === 0 && !$permitirNegro) || $entero > 0xFFFFFF) {
      return null;
    }
    $r = $entero & 0xFF;
    $g = ($entero >> 8) & 0xFF;
    $b = ($entero >> 16) & 0xFF;
    return sprintf('#%02x%02x%02x', $r, $g, $b);
  }

  /** Hex CSS (#rrggbb) a color OLE de VB. */
  private function cssAColorOle($valor): ?int
  {
    $s = strtolower(trim((string) ($valor ?? '')));
    if (!preg_match('/^#([0-9a-f]{6})$/', $s, $m)) {
      return null;
    }
    $r = hexdec(substr($m[1], 0, 2));
    $g = hexdec(substr($m[1], 2, 2));
    $b = hexdec(substr($m[1], 4, 2));
    return (int) ($r + ($g << 8) + ($b << 16));
  }

  /**
   * Imagen de un botón/artículo como data URL, para navegadores (móvil) que no pueden leer
   * el disco del PC de caja. Solo se sirven rutas que estén guardadas en un botón del teclado
   * (DefPlus.H_ICON) o en un artículo (Articulos.Imagen), nunca una ruta arbitraria.
   *
   * @return array{ok: bool, dataUrl: string, noExiste?: bool, message?: string}
   */
  public function imagenBoton(string $ruta): array
  {
    $ruta = trim($ruta);
    if ($ruta === '') {
      return ['ok' => true, 'dataUrl' => ''];
    }
    $mimes = [
      'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'gif' => 'image/gif',
      'webp' => 'image/webp', 'bmp' => 'image/bmp', 'ico' => 'image/x-icon',
    ];
    $mime = $mimes[strtolower(pathinfo($ruta, PATHINFO_EXTENSION))] ?? null;
    if ($mime === null) {
      return ['ok' => false, 'dataUrl' => '', 'message' => 'Formato de imagen no admitido'];
    }
    $nombre = basename(str_replace('\\', '/', $ruta));
    if (preg_match('/^[A-Za-z0-9._ -]+$/', $nombre) !== 1) {
      return ['ok' => false, 'dataUrl' => '', 'message' => 'Nombre de imagen no válido'];
    }
    if (!$this->imagenAsignada($ruta, $nombre)) {
      return ['ok' => false, 'dataUrl' => '', 'message' => 'Imagen no asignada a ningún botón ni artículo'];
    }
    $archivo = $this->localizarImagen($ruta, $nombre);
    if ($archivo === null) {
      return ['ok' => true, 'dataUrl' => '', 'noExiste' => true];
    }
    $tam = filesize($archivo);
    if ($tam === false || $tam > 5 * 1024 * 1024) {
      return ['ok' => false, 'dataUrl' => '', 'message' => 'La imagen no es válida o supera 5 MB'];
    }
    $bin = file_get_contents($archivo);
    if ($bin === false || $bin === '') {
      return ['ok' => true, 'dataUrl' => ''];
    }

    return ['ok' => true, 'dataUrl' => 'data:' . $mime . ';base64,' . base64_encode($bin)];
  }

  /**
   * La ruta guardada en la base puede ser de otro equipo (C:\... en local, /home/... en Hostinger).
   * Se considera asignada si esa ruta exacta, o una con el mismo nombre de fichero, está en un botón o artículo.
   */
  private function imagenAsignada(string $ruta, string $nombre): bool
  {
    $st = $this->pdo->prepare(
      'SELECT RTRIM(H_ICON) AS v FROM DefPlus WHERE RTRIM(H_ICON) LIKE :p1
       UNION ALL
       SELECT RTRIM(Imagen) AS v FROM Articulos WHERE RTRIM(Imagen) LIKE :p2'
    );
    $patron = '%' . $nombre;
    $st->execute(['p1' => $patron, 'p2' => $patron]);
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $valor) {
      $v = trim((string) $valor);
      if ($v === $ruta) {
        return true;
      }
      $n = basename(str_replace('\\', '/', $v));
      if (strcasecmp($n, $nombre) === 0) {
        return true;
      }
    }
    return false;
  }

  /**
   * Fichero de la imagen en este servidor: la ruta tal cual si existe; si no, el mismo nombre
   * dentro de la carpeta de productos (TPV_IMAGENES_DIR, o productos/ junto a la API).
   */
  private function localizarImagen(string $ruta, string $nombre): ?string
  {
    if (is_file($ruta)) {
      return $ruta;
    }
    foreach ($this->carpetasImagenes() as $dir) {
      $candidato = rtrim($dir, '/\\') . DIRECTORY_SEPARATOR . $nombre;
      if (is_file($candidato)) {
        return $candidato;
      }
    }
    return null;
  }

  /** @return list<string> */
  private function carpetasImagenes(): array
  {
    $carpetas = [];
    $configurada = trim((string) (getenv('TPV_IMAGENES_DIR') ?: ($_ENV['TPV_IMAGENES_DIR'] ?? '')));
    if ($configurada !== '') {
      $carpetas[] = $configurada;
    }
    // src/Services/Tpv -> raíz de la API. En Hostinger: <web>/api-descartes/ y <web>/productos/.
    $raizApi = dirname(__DIR__, 3);
    $carpetas[] = dirname($raizApi) . DIRECTORY_SEPARATOR . 'productos';
    // Local: descartes-api/ y descartes-gestion/public/productos/ son hermanos.
    $carpetas[] = dirname($raizApi) . DIRECTORY_SEPARATOR . 'descartes-gestion' . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'productos';
    return $carpetas;
  }

  private function trimOrNull($value): ?string
  {
    if ($value === null) {
      return null;
    }
    $s = trim((string) $value);
    return $s === '' ? null : $s;
  }
}
