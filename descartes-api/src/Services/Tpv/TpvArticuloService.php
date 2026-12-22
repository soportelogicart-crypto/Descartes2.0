<?php

declare(strict_types=1);

namespace Descartes\Api\Services\Tpv;

use Descartes\Api\Repositories\ArtBarrasRepository;
use Descartes\Api\Services\ArticuloPreciosConsultaService;
use Descartes\Api\Services\ArticuloPvpHistoricoService;
use PDO;

/** Precio de artículo para TPV según tarifa del puesto (006 US2). */
final class TpvArticuloService
{
  private PDO $pdo;
  private ArtBarrasRepository $barras;

  public function __construct(PDO $pdo, ArtBarrasRepository $barras)
  {
    $this->pdo = $pdo;
    $this->barras = $barras;
  }

  /**
   * Entrada por teclado o pistola: código, Alternativo o EAN (006 US5).
   *
   * @return array<string, mixed>|null
   */
  public function resolver(string $query, int $tarifa): ?array
  {
    $q = trim($query);
    if ($q === '') {
      throw new \InvalidArgumentException('Código o EAN obligatorio');
    }

    $hit = $this->barras->resolverReferencia($q);
    if ($hit === null) {
      return null;
    }

    $datos = $this->obtenerPrecio((string) $hit['codigo'], $tarifa);
    if ($datos === null) {
      return null;
    }

    $datos['matchPor'] = $hit['matchPor'];
    $unidades = (float) ($hit['unidadesPaquete'] ?? 1);
    $datos['unidadesPaquete'] = $unidades > 0 ? $unidades : 1.0;

    return $datos;
  }

  /**
   * Búsqueda por código, descripción o filtros (proveedor, familias, stock).
   *
   * @param array{
   *   proveedor?: string,
   *   macrofamilia?: string,
   *   familia?: string,
   *   subfamilia?: string,
   *   soloConStock?: bool
   * } $filtros
   * @param bool $conPrecios añade a cada artículo el PVP anterior y, con $verCompras, compras y margen
   * @return list<array<string, mixed>>
   */
  public function buscar(
    string $query,
    int $tarifa,
    int $limite = 30,
    string $ambito = 'todos',
    array $filtros = [],
    bool $conPrecios = false,
    bool $verCompras = false
  ): array
  {
    $q = trim($query);
    $filtroProveedor = trim((string) ($filtros['proveedor'] ?? ''));
    $filtroMacrofamilia = trim((string) ($filtros['macrofamilia'] ?? ''));
    $filtroFamilia = trim((string) ($filtros['familia'] ?? ''));
    $filtroSubfamilia = trim((string) ($filtros['subfamilia'] ?? ''));
    $soloConStock = !empty($filtros['soloConStock']);

    $hayFiltros = $filtroProveedor !== ''
      || $filtroMacrofamilia !== ''
      || $filtroFamilia !== ''
      || $filtroSubfamilia !== ''
      || $soloConStock;

    if ($q === '' && !$hayFiltros) {
      throw new \InvalidArgumentException('Texto de búsqueda o filtro obligatorio');
    }

    $tarifa = min(9, max(1, $tarifa > 0 ? $tarifa : 1));
    $col = 'PrecioVen' . $tarifa;
    // Si la tarifa pedida está a cero, la búsqueda enseña el precio de la tarifa 1.
    $colBase = $tarifa === 1 ? '' : ', a.PrecioVen1 AS PrecioBase';
    $limite = min(100, max(1, $limite));
    $ambito = strtolower(trim($ambito));
    if (!in_array($ambito, ['todos', 'articulo', 'macrofamilia', 'familia', 'subfamilia', 'agrupacion'], true)) {
      throw new \InvalidArgumentException('Ámbito de búsqueda no válido');
    }

    // Un texto de 4 a 18 dígitos también puede ser un EAN de ArtBarras (igual que en la entrada directa).
    $ean = $q !== '' && preg_match('/^\d{4,18}$/', $q) === 1 ? $q : null;

    $campos = [
      'articulo' => [
        "LTRIM(RTRIM(a.Codigo)) = :artExacto",
        "a.Codigo LIKE :artCodigo",
        "a.Descripcion LIKE :artDescripcion",
      ],
      'macrofamilia' => [
        "mf.Codigo LIKE :macroCodigo",
        "mf.Descripcion LIKE :macroDescripcion",
      ],
      'familia' => [
        "f.Codigo LIKE :familiaCodigo",
        "f.Descripcion LIKE :familiaDescripcion",
      ],
      'subfamilia' => [
        "sf.Subfamilia LIKE :subfamiliaCodigo",
        "sf.[Descripción] LIKE :subfamiliaDescripcion",
      ],
      'agrupacion' => [
        "CAST(ag.Codigo AS NVARCHAR(30)) LIKE :agrupacionCodigo",
        "ag.Descripcion LIKE :agrupacionDescripcion",
      ],
    ];
    $seleccion = $ambito === 'todos' ? array_keys($campos) : [$ambito];
    if ($ean !== null && in_array('articulo', $seleccion, true)) {
      $campos['articulo'][] = "EXISTS (SELECT 1 FROM ArtBarras b
        WHERE LTRIM(RTRIM(b.Codigo)) = LTRIM(RTRIM(a.Codigo))
          AND LTRIM(RTRIM(STR(b.Ean, 18, 0))) = :artEan)";
    }

    $where = ["(a.FechaBaja IS NULL OR LTRIM(RTRIM(CAST(a.FechaBaja AS NVARCHAR(30)))) = '')"];
    $params = [];

    if ($q !== '') {
      $condiciones = [];
      foreach ($seleccion as $tipo) {
        array_push($condiciones, ...$campos[$tipo]);
      }
      if ($ambito === 'todos') {
        $condiciones[] = "p.Codigo LIKE :provCodigo";
        $condiciones[] = "ISNULL(p.RazonSocial, '') LIKE :provNombre";
        $params['provCodigo'] = $q . '%';
        $params['provNombre'] = '%' . $q . '%';
      }
      $where[] = '(' . implode(' OR ', $condiciones) . ')';

      if (in_array('articulo', $seleccion, true)) {
        $params += [
          'artExacto' => $q,
          'artCodigo' => $q . '%',
          'artDescripcion' => '%' . $q . '%',
        ];
        if ($ean !== null) {
          $params['artEan'] = $ean;
        }
      }
      foreach ([
        'macro' => 'macrofamilia',
        'familia' => 'familia',
        'subfamilia' => 'subfamilia',
        'agrupacion' => 'agrupacion',
      ] as $prefijo => $tipo) {
        if (!in_array($tipo, $seleccion, true)) {
          continue;
        }
        $params[$prefijo . 'Codigo'] = $q . '%';
        $params[$prefijo . 'Descripcion'] = '%' . $q . '%';
      }
    }

    if ($filtroProveedor !== '') {
      $where[] = 'LTRIM(RTRIM(a.UltProveedor)) = :filtroProveedor';
      $params['filtroProveedor'] = $filtroProveedor;
    }
    if ($filtroMacrofamilia !== '') {
      $where[] = 'LTRIM(RTRIM(f.MacroFamilia)) = :filtroMacrofamilia';
      $params['filtroMacrofamilia'] = $filtroMacrofamilia;
    }
    if ($filtroFamilia !== '') {
      $where[] = 'LTRIM(RTRIM(a.Familia)) = :filtroFamilia';
      $params['filtroFamilia'] = $filtroFamilia;
    }
    if ($filtroSubfamilia !== '') {
      $where[] = 'LTRIM(RTRIM(a.Subfamilia)) = :filtroSubfamilia';
      $params['filtroSubfamilia'] = $filtroSubfamilia;
    }
    if ($soloConStock) {
      $where[] = '(SELECT ISNULL(SUM(
        ISNULL(s.[Entradas], 0) - ISNULL(s.[Salidas], 0) - ISNULL(s.[Ventas], 0)
        + ISNULL(s.[TraspasosEntradas], 0) - ISNULL(s.[TraspasosSalidas], 0)
      ), 0) FROM [Stock] s WHERE s.[Codigo] = a.[Codigo]) > 0.0001';
    }

    $orderBy = $q !== ''
      ? 'CASE WHEN LTRIM(RTRIM(a.Codigo)) = :ordenExacto THEN 0 ELSE 1 END, a.Descripcion'
      : 'a.Descripcion';
    if ($q !== '') {
      $params['ordenExacto'] = $q;
    }

    // ODBC no permite reutilizar un parámetro con nombre en varias posiciones.
    $st = $this->pdo->prepare(
      "SELECT TOP {$limite} a.Codigo, a.Descripcion, a.{$col} AS PrecioTarifa{$colBase}, a.FechaBaja,
              RTRIM(a.Imagen) AS Imagen,
              i.PjeIVA AS PjeIva,
              p.Codigo AS ProveedorCodigo, p.RazonSocial AS ProveedorNombre,
              f.Codigo AS FamiliaCodigo, f.Descripcion AS FamiliaDescripcion,
              sf.Subfamilia AS SubfamiliaCodigo, sf.[Descripción] AS SubfamiliaDescripcion,
              mf.Codigo AS MacroFamiliaCodigo, mf.Descripcion AS MacroFamiliaDescripcion,
              ag.Codigo AS AgrupacionCodigo, ag.Descripcion AS AgrupacionDescripcion
       FROM Articulos a
       LEFT JOIN Impuestos i ON a.Impuesto = i.Codigo
       LEFT JOIN Proveedores p ON LTRIM(RTRIM(p.Codigo)) = LTRIM(RTRIM(a.UltProveedor))
       LEFT JOIN Familias f ON LTRIM(RTRIM(f.Codigo)) = LTRIM(RTRIM(a.Familia))
       LEFT JOIN Subfamilias sf
         ON LTRIM(RTRIM(sf.Subfamilia)) = LTRIM(RTRIM(a.Subfamilia))
        AND LTRIM(RTRIM(sf.Familia)) = LTRIM(RTRIM(a.Familia))
       LEFT JOIN MacroFamilias mf ON LTRIM(RTRIM(mf.Codigo)) = LTRIM(RTRIM(f.MacroFamilia))
       LEFT JOIN Agrupaciones ag
         ON LTRIM(RTRIM(CAST(ag.Codigo AS NVARCHAR(30)))) =
            LTRIM(RTRIM(CAST(a.Agrupacion AS NVARCHAR(30))))
       WHERE " . implode(' AND ', $where) . "
       ORDER BY {$orderBy}"
    );
    $st->execute($params);

    $items = [];
    $codigos = [];
    while ($row = $st->fetch(PDO::FETCH_ASSOC)) {
      $codigo = trim((string) ($row['Codigo'] ?? ''));
      if ($codigo !== '') {
        $codigos[] = $codigo;
      }
      $items[] = [
        'codigo' => $codigo,
        'descripcion' => trim((string) ($row['Descripcion'] ?? '')),
        ...$this->describirPrecio(
          (float) ($row['PrecioTarifa'] ?? 0),
          isset($row['PrecioBase']) ? (float) $row['PrecioBase'] : null,
          $tarifa
        ),
        'iva' => isset($row['PjeIva']) && (float) $row['PjeIva'] > 0 ? (float) $row['PjeIva'] : 21.0,
        'bloqueado' => false,
        'stock' => 0.0,
        // Ruta de la foto (Articulos.Imagen); '' si el artículo no tiene.
        'imagen' => trim((string) ($row['Imagen'] ?? '')),
        'proveedorCodigo' => trim((string) ($row['ProveedorCodigo'] ?? '')),
        'proveedorNombre' => trim((string) ($row['ProveedorNombre'] ?? '')),
        'familiaCodigo' => trim((string) ($row['FamiliaCodigo'] ?? '')),
        'familiaDescripcion' => trim((string) ($row['FamiliaDescripcion'] ?? '')),
        'subfamiliaCodigo' => trim((string) ($row['SubfamiliaCodigo'] ?? '')),
        'subfamiliaDescripcion' => trim((string) ($row['SubfamiliaDescripcion'] ?? '')),
        'macroFamiliaCodigo' => trim((string) ($row['MacroFamiliaCodigo'] ?? '')),
        'macroFamiliaDescripcion' => trim((string) ($row['MacroFamiliaDescripcion'] ?? '')),
        'agrupacionCodigo' => trim((string) ($row['AgrupacionCodigo'] ?? '')),
        'agrupacionDescripcion' => trim((string) ($row['AgrupacionDescripcion'] ?? '')),
      ];
    }

    if ($codigos !== []) {
      $stocks = $this->stockPorArticulos($codigos);
      foreach ($items as &$item) {
        $item['stock'] = $stocks[$item['codigo']] ?? 0.0;
      }
      unset($item);
    }

    if ($conPrecios) {
      // Si la tarifa del puesto está a cero se vende a la 1: el anterior debe ser el de esa misma tarifa.
      $items = (new ArticuloPreciosConsultaService($this->pdo))->anexar(
        $items,
        static fn (array $item): array => [
          $item['origenPrecio'] === 'tarifa1' ? 1 : (int) $item['tarifa'],
          (float) $item['precio'],
        ],
        $verCompras
      );
    }

    return $items;
  }

  /**
   * Stock total por código solo para los artículos devueltos (consulta indexada con IN).
   *
   * @param list<string> $codigos
   * @return array<string, float>
   */
  private function stockPorArticulos(array $codigos): array
  {
    $unicos = array_values(array_unique(array_filter($codigos, static fn (string $c): bool => $c !== '')));
    if ($unicos === []) {
      return [];
    }

    $placeholders = [];
    $params = [];
    foreach ($unicos as $i => $codigo) {
      $key = 'c' . $i;
      $placeholders[] = ':' . $key;
      $params[$key] = $codigo;
    }

    $st = $this->pdo->prepare(
      'SELECT s.[Codigo] AS Codigo,
              SUM(
                ISNULL(s.[Entradas], 0) - ISNULL(s.[Salidas], 0) - ISNULL(s.[Ventas], 0)
                + ISNULL(s.[TraspasosEntradas], 0) - ISNULL(s.[TraspasosSalidas], 0)
              ) AS StockTotal
       FROM [Stock] s
       WHERE s.[Codigo] IN (' . implode(', ', $placeholders) . ')
       GROUP BY s.[Codigo]'
    );
    $st->execute($params);

    $out = [];
    while ($row = $st->fetch(PDO::FETCH_ASSOC)) {
      $cod = trim((string) ($row['Codigo'] ?? ''));
      if ($cod !== '') {
        $out[$cod] = round((float) ($row['StockTotal'] ?? 0), 4);
      }
    }
    return $out;
  }

  /**
   * Listas ligeras de filtros para el buscador de artículos del TPV (una sola petición).
   *
   * @return array{
   *   proveedores: list<array{codigo: string, nombre: string}>,
   *   macrofamilias: list<array{codigo: string, nombre: string}>,
   *   familias: list<array{codigo: string, nombre: string, padre: string}>,
   *   subfamilias: list<array{codigo: string, nombre: string, padre: string}>
   * }
   */
  public function listarFiltros(): array
  {
    $proveedores = [];
    $st = $this->pdo->query(
      "SELECT RTRIM([Codigo]) AS Codigo, RTRIM(ISNULL([RazonSocial], '')) AS Nombre
       FROM [Proveedores]
       WHERE [Codigo] IS NOT NULL AND RTRIM([Codigo]) <> ''
       ORDER BY [RazonSocial], [Codigo]"
    );
    while ($row = $st->fetch(PDO::FETCH_ASSOC)) {
      $cod = trim((string) ($row['Codigo'] ?? ''));
      if ($cod === '') continue;
      $nom = trim((string) ($row['Nombre'] ?? ''));
      $proveedores[] = ['codigo' => $cod, 'nombre' => $nom !== '' ? $nom : $cod];
    }

    $macrofamilias = [];
    $st = $this->pdo->query(
      "SELECT RTRIM([Codigo]) AS Codigo, RTRIM(ISNULL([Descripcion], '')) AS Nombre
       FROM [MacroFamilias]
       WHERE [Codigo] IS NOT NULL AND RTRIM([Codigo]) <> ''
       ORDER BY [Descripcion], [Codigo]"
    );
    while ($row = $st->fetch(PDO::FETCH_ASSOC)) {
      $cod = trim((string) ($row['Codigo'] ?? ''));
      if ($cod === '') continue;
      $nom = trim((string) ($row['Nombre'] ?? ''));
      $macrofamilias[] = ['codigo' => $cod, 'nombre' => $nom !== '' ? $nom : $cod];
    }

    $familias = [];
    $st = $this->pdo->query(
      "SELECT RTRIM([Codigo]) AS Codigo,
              RTRIM(ISNULL([Descripcion], '')) AS Nombre,
              RTRIM(ISNULL([MacroFamilia], '')) AS Padre
       FROM [Familias]
       WHERE [Codigo] IS NOT NULL AND RTRIM([Codigo]) <> ''
       ORDER BY [Descripcion], [Codigo]"
    );
    while ($row = $st->fetch(PDO::FETCH_ASSOC)) {
      $cod = trim((string) ($row['Codigo'] ?? ''));
      if ($cod === '') continue;
      $nom = trim((string) ($row['Nombre'] ?? ''));
      $familias[] = [
        'codigo' => $cod,
        'nombre' => $nom !== '' ? $nom : $cod,
        'padre' => trim((string) ($row['Padre'] ?? '')),
      ];
    }

    $subfamilias = [];
    $st = $this->pdo->query(
      "SELECT RTRIM([Subfamilia]) AS Codigo,
              RTRIM(ISNULL([Descripción], '')) AS Nombre,
              RTRIM(ISNULL([Familia], '')) AS Padre
       FROM [Subfamilias]
       WHERE [Subfamilia] IS NOT NULL AND RTRIM([Subfamilia]) <> ''
       ORDER BY [Descripción], [Subfamilia]"
    );
    while ($row = $st->fetch(PDO::FETCH_ASSOC)) {
      $cod = trim((string) ($row['Codigo'] ?? ''));
      if ($cod === '') continue;
      $nom = trim((string) ($row['Nombre'] ?? ''));
      $subfamilias[] = [
        'codigo' => $cod,
        'nombre' => $nom !== '' ? $nom : $cod,
        'padre' => trim((string) ($row['Padre'] ?? '')),
      ];
    }

    return [
      'proveedores' => $proveedores,
      'macrofamilias' => $macrofamilias,
      'familias' => $familias,
      'subfamilias' => $subfamilias,
    ];
  }

  /**
   * @return array<string, mixed>|null
   */
  public function obtenerPrecio(string $codigo, int $tarifa): ?array
  {
    $codigo = trim($codigo);
    if ($codigo === '') {
      throw new \InvalidArgumentException('Código de artículo obligatorio');
    }

    $tarifa = min(9, max(1, $tarifa > 0 ? $tarifa : 1));
    $col = 'PrecioVen' . $tarifa;
    $colBase = $tarifa === 1 ? '' : ', a.PrecioVen1 AS PrecioBase';

    $st = $this->pdo->prepare(
      "SELECT a.Codigo, a.Descripcion, a.{$col} AS PrecioTarifa{$colBase}, a.FechaBaja,
              i.PjeIVA AS PjeIva
       FROM Articulos a
       LEFT JOIN Impuestos i ON a.Impuesto = i.Codigo
       WHERE a.Codigo = :c"
    );
    $st->execute(['c' => $codigo]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
      return null;
    }

    $fechaBaja = $row['FechaBaja'] ?? null;
    $bloqueado = $fechaBaja !== null && trim((string) $fechaBaja) !== '';

    return [
      'codigo' => trim((string) ($row['Codigo'] ?? $codigo)),
      'descripcion' => trim((string) ($row['Descripcion'] ?? '')),
      ...$this->describirPrecio(
        (float) ($row['PrecioTarifa'] ?? 0),
        isset($row['PrecioBase']) ? (float) $row['PrecioBase'] : null,
        $tarifa
      ),
      'iva' => isset($row['PjeIva']) && (float) $row['PjeIva'] > 0 ? (float) $row['PjeIva'] : 21.0,
      'bloqueado' => $bloqueado,
    ];
  }

  /**
   * Guarda el precio de venta de una tarifa (1 a 9) en el artículo.
   *
   * @return array<string, mixed> el artículo con su precio ya actualizado
   */
  public function guardarPrecioTarifa(string $codigo, int $tarifa, float $precio): array
  {
    $codigo = trim($codigo);
    if ($codigo === '') {
      throw new \InvalidArgumentException('Código de artículo obligatorio');
    }
    if ($tarifa < 1 || $tarifa > 9) {
      throw new \InvalidArgumentException('La tarifa debe estar entre 1 y 9');
    }
    $precio = round($precio, 2);
    if (!($precio > 0)) {
      throw new \InvalidArgumentException('El precio debe ser mayor que cero');
    }
    if ($this->obtenerPrecio($codigo, $tarifa) === null) {
      throw new \InvalidArgumentException('Artículo no encontrado');
    }

    $col = 'PrecioVen' . $tarifa;
    $historico = new ArticuloPvpHistoricoService($this->pdo);
    $antes = $historico->precios($codigo);
    $st = $this->pdo->prepare("UPDATE Articulos SET {$col} = :p, LUpdate = :f WHERE Codigo = :c");
    $st->execute(['p' => $precio, 'f' => date('Y-m-d H:i:s'), 'c' => $codigo]);
    $historico->registrarCambios($codigo, $antes, 'TPV');

    return $this->obtenerPrecio($codigo, $tarifa) ?? [];
  }

  /**
   * Precio que se aplica y de dónde sale, para que la caja pueda preguntar al cajero.
   *
   * origenPrecio: «tarifa» (la tarifa pedida tiene precio), «tarifa1» (la pedida está a cero y se
   * ofrece la 1) o «ninguno» (las dos están a cero).
   *
   * @return array{precio: float, tarifa: int, precioTarifa: float, precioBase: float, origenPrecio: string}
   */
  private function describirPrecio(float $deTarifa, ?float $deTarifa1, int $tarifa): array
  {
    $base = $tarifa === 1 ? $deTarifa : $deTarifa1;
    if ($deTarifa > 0) {
      $origen = 'tarifa';
    } elseif ($tarifa !== 1 && $base !== null && $base > 0) {
      $origen = 'tarifa1';
    } else {
      $origen = 'ninguno';
    }

    return [
      'precio' => $this->precioEfectivo($deTarifa, $deTarifa1, $tarifa),
      'tarifa' => $tarifa,
      'precioTarifa' => $deTarifa,
      'precioBase' => $base ?? 0.0,
      'origenPrecio' => $origen,
    ];
  }

  /**
   * La tarifa pedida manda. Si está a cero y no es la 1, se usa el PVP de la tarifa 1.
   * Si las dos están a cero, el precio queda a cero para que la caja avise.
   */
  private function precioEfectivo(float $deTarifa, ?float $deTarifa1, int $tarifa): float
  {
    if ($deTarifa > 0 || $tarifa === 1) {
      return $deTarifa;
    }
    return $deTarifa1 !== null && $deTarifa1 > 0 ? $deTarifa1 : 0.0;
  }
}
