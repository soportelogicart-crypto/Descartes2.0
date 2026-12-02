<?php

declare(strict_types=1);

namespace Descartes\Api\Services\Restaurante;

use PDO;

/**
 * Salas, mesas y cuentas abiertas por mesa.
 *
 * Una mesa abierta es un ticket TPV normal (FacturaTipo=R, Estado=B, Sesion=0, Factura=0)
 * con AlbaranesVentasCab.Mesa = número de mesa. Al cobrarse se le asigna Sesion y deja de
 * estar abierto, por lo que la mesa queda libre y la venta sigue el circuito normal de arqueo.
 */
final class RestauranteService
{
  private const FORMAS = ['cuadrada', 'redonda', 'rectangular'];
  private const MESA_MAX = 32767;

  private PDO $pdo;

  public function __construct(PDO $pdo)
  {
    $this->pdo = $pdo;
    // Crea las tablas nuevas (adornos del plano) en la primera petición, sin un paso de migración aparte.
    RestauranteSchema::asegurar($pdo);
  }

  private const ADORNOS = ['planta', 'muro', 'barra', 'puerta', 'ventana', 'columna'];

  /**
   * @param string $sesion terminal que pide el mapa: sus propias reservas no se marcan como «en uso».
   * @return array{salas: list<array<string, mixed>>, mesas: list<array<string, mixed>>, adornos: list<array<string, mixed>>, skin: string}
   */
  public function mapa(string $empresa, string $sesion = ''): array
  {
    $empresa = $this->empresa($empresa);
    $this->asegurarActivo($empresa);
    $sesion = trim($sesion);

    $salas = $this->filas(
      'SELECT Sala, Nombre, Orden, Ancho, Alto, Tarifa FROM RestSalas
       WHERE Empresa = :empresa AND Baja = 0 ORDER BY Orden, Sala',
      ['empresa' => $empresa]
    );
    $mesas = $this->filas(
      'SELECT Mesa, Sala, Nombre, Asientos, X, Y, Ancho, Alto, Forma FROM RestMesas
       WHERE Empresa = :empresa AND Baja = 0 ORDER BY Sala, Mesa',
      ['empresa' => $empresa]
    );

    // Reservas vigentes: cuentas que otro terminal está usando ahora mismo.
    $reservas = [];
    foreach ($this->filas(
      'SELECT Tipo, Albaran, Sesion, Puesto, Usuario FROM RestCuentaBloqueos
       WHERE Empresa = :empresa AND Latido >= NOW() - INTERVAL ' . self::BLOQUEO_SEGUNDOS . ' SECOND',
      ['empresa' => $empresa]
    ) as $r) {
      $reservas[trim((string) $r['Tipo']) . '|' . (int) $r['Albaran']] = [
        'sesion' => (string) $r['Sesion'],
        'puesto' => trim((string) $r['Puesto']),
        'usuario' => trim((string) $r['Usuario']),
      ];
    }

    $abiertas = [];
    foreach ($this->cuentasAbiertas($empresa, null) as $cuenta) {
      $reserva = $reservas[$cuenta['tipo'] . '|' . $cuenta['albaran']] ?? null;
      $cuenta['enUso'] = ($reserva !== null && $reserva['sesion'] !== $sesion)
        ? ['puesto' => $reserva['puesto'], 'usuario' => $reserva['usuario']]
        : null;
      $abiertas[(int) $cuenta['mesa']] = $cuenta;
    }

    return [
      'salas' => array_map(static fn (array $s): array => [
        'sala' => (int) $s['Sala'],
        'nombre' => trim((string) $s['Nombre']),
        'orden' => (int) $s['Orden'],
        'ancho' => (int) $s['Ancho'],
        'alto' => (int) $s['Alto'],
        'tarifa' => max(1, min(9, (int) ($s['Tarifa'] ?? 1))),
      ], $salas),
      'mesas' => array_map(function (array $m) use ($abiertas): array {
        $mesa = (int) $m['Mesa'];
        $cuenta = $abiertas[$mesa] ?? null;
        return [
          'mesa' => $mesa,
          'sala' => (int) $m['Sala'],
          'nombre' => trim((string) ($m['Nombre'] ?? '')),
          'asientos' => (int) $m['Asientos'],
          'x' => (int) $m['X'],
          'y' => (int) $m['Y'],
          'ancho' => (int) $m['Ancho'],
          'alto' => (int) $m['Alto'],
          'forma' => trim((string) $m['Forma']),
          'ocupada' => $cuenta !== null,
          'cuenta' => $cuenta,
        ];
      }, $mesas),
      'adornos' => array_map(static fn (array $a): array => [
        'id' => (int) $a['Id'],
        'sala' => (int) $a['Sala'],
        'tipo' => trim((string) $a['Tipo']),
        'x' => (int) $a['X'],
        'y' => (int) $a['Y'],
        'ancho' => (int) $a['Ancho'],
        'alto' => (int) $a['Alto'],
      ], $this->filas(
        'SELECT Id, Sala, Tipo, X, Y, Ancho, Alto FROM RestAdornos
         WHERE Empresa = :empresa ORDER BY Sala, Id',
        ['empresa' => $empresa]
      )),
      'skin' => RestauranteSkin::de($this->pdo, $empresa),
    ];
  }

  /** @return array<string, mixed> */
  public function guardarSala(string $empresa, ?int $sala, array $datos): array
  {
    $empresa = $this->empresa($empresa);
    $this->asegurarActivo($empresa);
    $nombre = $this->texto($datos['nombre'] ?? '', 50, 'Nombre de la sala');
    $orden = $this->entero($datos['orden'] ?? 0, 0, 999, 'Orden');
    $ancho = $this->entero($datos['ancho'] ?? 800, 200, 3000, 'Ancho');
    $alto = $this->entero($datos['alto'] ?? 500, 200, 3000, 'Alto');
    // Sin «tarifa» en la petición se conserva la actual (sala nueva: tarifa 1).
    $tarifa = array_key_exists('tarifa', $datos) ? $this->entero($datos['tarifa'], 1, 9, 'Tarifa') : null;

    if ($sala === null) {
      $st = $this->pdo->prepare('SELECT COALESCE(MAX(Sala), 0) + 1 FROM RestSalas WHERE Empresa = :empresa');
      $st->execute(['empresa' => $empresa]);
      $sala = (int) $st->fetchColumn();
    }
    if ($sala < 1 || $sala > 999) {
      throw new \InvalidArgumentException('Número de sala no válido');
    }

    $this->pdo->prepare(
      'INSERT INTO RestSalas (Empresa, Sala, Nombre, Orden, Ancho, Alto, Tarifa, Baja)
       VALUES (:empresa, :sala, :nombre, :orden, :ancho, :alto, COALESCE(:tarifa, 1), 0)
       ON DUPLICATE KEY UPDATE Nombre = VALUES(Nombre), Orden = VALUES(Orden),
         Ancho = VALUES(Ancho), Alto = VALUES(Alto), Tarifa = COALESCE(:tarifa2, Tarifa), Baja = 0'
    )->execute(['empresa' => $empresa, 'sala' => $sala, 'nombre' => $nombre, 'orden' => $orden,
      'ancho' => $ancho, 'alto' => $alto, 'tarifa' => $tarifa, 'tarifa2' => $tarifa]);

    $st = $this->pdo->prepare('SELECT Tarifa FROM RestSalas WHERE Empresa = :empresa AND Sala = :sala');
    $st->execute(['empresa' => $empresa, 'sala' => $sala]);
    $tarifaFinal = max(1, min(9, (int) $st->fetchColumn()));

    return ['sala' => $sala, 'nombre' => $nombre, 'orden' => $orden, 'ancho' => $ancho, 'alto' => $alto, 'tarifa' => $tarifaFinal];
  }

  public function eliminarSala(string $empresa, int $sala): void
  {
    $empresa = $this->empresa($empresa);
    $this->asegurarActivo($empresa);
    $st = $this->pdo->prepare(
      'SELECT COUNT(*) FROM RestMesas WHERE Empresa = :empresa AND Sala = :sala AND Baja = 0'
    );
    $st->execute(['empresa' => $empresa, 'sala' => $sala]);
    if ((int) $st->fetchColumn() > 0) {
      throw new \RuntimeException('La sala tiene mesas. Elimínelas antes.', 409);
    }
    $this->pdo->prepare('DELETE FROM RestAdornos WHERE Empresa = :empresa AND Sala = :sala')
      ->execute(['empresa' => $empresa, 'sala' => $sala]);
    $this->pdo->prepare('UPDATE RestSalas SET Baja = 1 WHERE Empresa = :empresa AND Sala = :sala')
      ->execute(['empresa' => $empresa, 'sala' => $sala]);
  }

  /** @return array<string, mixed> */
  public function crearAdorno(string $empresa, array $datos): array
  {
    $empresa = $this->empresa($empresa);
    $this->asegurarActivo($empresa);
    $sala = $this->entero($datos['sala'] ?? 0, 1, 999, 'Sala');
    $tipo = $this->tipoAdorno($datos['tipo'] ?? '');
    $caja = $this->cajaAdorno($datos, $sala, $empresa);
    $this->pdo->prepare(
      'INSERT INTO RestAdornos (Empresa, Sala, Tipo, X, Y, Ancho, Alto)
       VALUES (:empresa, :sala, :tipo, :x, :y, :ancho, :alto)'
    )->execute([
      'empresa' => $empresa,
      'sala' => $sala,
      'tipo' => $tipo,
      'x' => $caja['x'],
      'y' => $caja['y'],
      'ancho' => $caja['ancho'],
      'alto' => $caja['alto'],
    ]);
    return ['id' => (int) $this->pdo->lastInsertId(), 'sala' => $sala, 'tipo' => $tipo] + $caja;
  }

  /** @return array<string, mixed> */
  public function guardarAdorno(string $empresa, int $id, array $datos): array
  {
    $empresa = $this->empresa($empresa);
    $this->asegurarActivo($empresa);
    $st = $this->pdo->prepare('SELECT Sala, Tipo FROM RestAdornos WHERE Id = :id AND Empresa = :empresa');
    $st->execute(['id' => $id, 'empresa' => $empresa]);
    $fila = $st->fetch();
    if (!$fila) {
      throw new \RuntimeException('El adorno no existe', 404);
    }
    $sala = (int) $fila['Sala'];
    $caja = $this->cajaAdorno($datos, $sala, $empresa);
    $this->pdo->prepare(
      'UPDATE RestAdornos SET X = :x, Y = :y, Ancho = :ancho, Alto = :alto WHERE Id = :id AND Empresa = :empresa'
    )->execute(['id' => $id, 'empresa' => $empresa] + $caja);
    return ['id' => $id, 'sala' => $sala, 'tipo' => (string) $fila['Tipo']] + $caja;
  }

  public function eliminarAdorno(string $empresa, int $id): void
  {
    $empresa = $this->empresa($empresa);
    $this->asegurarActivo($empresa);
    $this->pdo->prepare('DELETE FROM RestAdornos WHERE Id = :id AND Empresa = :empresa')
      ->execute(['id' => $id, 'empresa' => $empresa]);
  }

  private function tipoAdorno(mixed $tipo): string
  {
    $tipo = strtolower(trim((string) $tipo));
    if (!in_array($tipo, self::ADORNOS, true)) {
      throw new \InvalidArgumentException('Tipo de adorno no válido');
    }
    return $tipo;
  }

  /**
   * Posición y tamaño de un adorno, comprobando que cabe en su sala.
   *
   * @param array<string, mixed> $datos
   * @return array{x: int, y: int, ancho: int, alto: int}
   */
  private function cajaAdorno(array $datos, int $sala, string $empresa): array
  {
    $st = $this->pdo->prepare(
      'SELECT Ancho, Alto FROM RestSalas WHERE Empresa = :empresa AND Sala = :sala AND Baja = 0'
    );
    $st->execute(['empresa' => $empresa, 'sala' => $sala]);
    $fila = $st->fetch();
    if (!$fila) {
      throw new \InvalidArgumentException('La sala no existe');
    }
    $x = $this->entero($datos['x'] ?? 0, 0, 3000, 'X');
    $y = $this->entero($datos['y'] ?? 0, 0, 3000, 'Y');
    $ancho = $this->entero($datos['ancho'] ?? 40, 10, 1000, 'Ancho');
    $alto = $this->entero($datos['alto'] ?? 40, 10, 1000, 'Alto');
    if ($x + $ancho > (int) $fila['Ancho'] || $y + $alto > (int) $fila['Alto']) {
      throw new \InvalidArgumentException('El adorno no cabe en la sala');
    }
    return compact('x', 'y', 'ancho', 'alto');
  }

  /** @return array<string, mixed> */
  public function guardarMesa(string $empresa, int $mesa, array $datos): array
  {
    $empresa = $this->empresa($empresa);
    $this->asegurarActivo($empresa);
    if ($mesa < 1 || $mesa > self::MESA_MAX) {
      throw new \InvalidArgumentException('Número de mesa no válido');
    }
    $sala = $this->entero($datos['sala'] ?? 1, 1, 999, 'Sala');
    $nombre = $this->texto($datos['nombre'] ?? '', 20, 'Nombre de la mesa', true);
    $asientos = $this->entero($datos['asientos'] ?? 4, 1, 50, 'Asientos');
    $x = $this->entero($datos['x'] ?? 0, 0, 3000, 'X');
    $y = $this->entero($datos['y'] ?? 0, 0, 3000, 'Y');
    $ancho = $this->entero($datos['ancho'] ?? 80, 40, 1000, 'Ancho');
    $alto = $this->entero($datos['alto'] ?? 80, 40, 1000, 'Alto');
    $forma = (string) ($datos['forma'] ?? 'cuadrada');
    if (!in_array($forma, self::FORMAS, true)) {
      throw new \InvalidArgumentException('Forma de mesa no válida');
    }

    $this->pdo->beginTransaction();
    try {
      // Bloquea la sala: dos guardados a la vez en el mismo plano no pueden solaparse.
      $st = $this->pdo->prepare(
        'SELECT 1 FROM RestSalas WHERE Empresa = :empresa AND Sala = :sala AND Baja = 0 FOR UPDATE'
      );
      $st->execute(['empresa' => $empresa, 'sala' => $sala]);
      if (!$st->fetchColumn()) {
        throw new \InvalidArgumentException('La sala no existe');
      }

      $otras = $this->filas(
        'SELECT Mesa, X, Y, Ancho, Alto FROM RestMesas
         WHERE Empresa = :empresa AND Sala = :sala AND Baja = 0 AND Mesa <> :mesa',
        ['empresa' => $empresa, 'sala' => $sala, 'mesa' => $mesa]
      );
      foreach ($otras as $o) {
        if (
          $x < (int) $o['X'] + (int) $o['Ancho'] && (int) $o['X'] < $x + $ancho
          && $y < (int) $o['Y'] + (int) $o['Alto'] && (int) $o['Y'] < $y + $alto
        ) {
          throw new \RuntimeException('La mesa se solapa con la mesa ' . (int) $o['Mesa'], 409);
        }
      }

      $this->pdo->prepare(
        'INSERT INTO RestMesas (Empresa, Mesa, Sala, Nombre, Asientos, X, Y, Ancho, Alto, Forma, Baja)
         VALUES (:empresa, :mesa, :sala, :nombre, :asientos, :x, :y, :ancho, :alto, :forma, 0)
         ON DUPLICATE KEY UPDATE Sala = VALUES(Sala), Nombre = VALUES(Nombre), Asientos = VALUES(Asientos),
           X = VALUES(X), Y = VALUES(Y), Ancho = VALUES(Ancho), Alto = VALUES(Alto),
           Forma = VALUES(Forma), Baja = 0'
      )->execute(compact('empresa', 'mesa', 'sala', 'nombre', 'asientos', 'x', 'y', 'ancho', 'alto', 'forma'));

      $this->pdo->commit();
    } catch (\Throwable $e) {
      $this->pdo->rollBack();
      throw $e;
    }

    return compact('mesa', 'sala', 'nombre', 'asientos', 'x', 'y', 'ancho', 'alto', 'forma');
  }

  public function eliminarMesa(string $empresa, int $mesa): void
  {
    $empresa = $this->empresa($empresa);
    $this->asegurarActivo($empresa);
    if ($this->cuentasAbiertas($empresa, $mesa) !== []) {
      throw new \RuntimeException('La mesa tiene una cuenta abierta', 409);
    }
    $this->pdo->prepare('UPDATE RestMesas SET Baja = 1 WHERE Empresa = :empresa AND Mesa = :mesa')
      ->execute(['empresa' => $empresa, 'mesa' => $mesa]);
  }

  /**
   * Asigna la mesa a un ticket abierto del puesto. Bloquea la fila de la mesa para que
   * dos camareros no abran la misma a la vez.
   *
   * @return array<string, mixed>
   */
  public function vincularTicket(
    string $empresa,
    string $tipo,
    int $albaran,
    string $puesto,
    int $mesa,
    int $comensales
  ): array {
    $empresa = $this->empresa($empresa);
    $this->asegurarActivo($empresa);
    $puesto = trim($puesto);
    if ($albaran <= 0 || trim($tipo) === '' || $puesto === '') {
      throw new \InvalidArgumentException('Documento o puesto no válido');
    }
    $comensales = $this->entero($comensales, 1, 99, 'Comensales');

    $this->pdo->beginTransaction();
    try {
      $st = $this->pdo->prepare(
        'SELECT Mesa FROM RestMesas WHERE Empresa = :empresa AND Mesa = :mesa AND Baja = 0 FOR UPDATE'
      );
      $st->execute(['empresa' => $empresa, 'mesa' => $mesa]);
      if ($st->fetchColumn() === false) {
        throw new \RuntimeException('La mesa no existe', 404);
      }

      $otras = array_filter(
        $this->cuentasAbiertas($empresa, $mesa),
        static fn (array $c): bool => !((string) $c['tipo'] === $tipo && (int) $c['albaran'] === $albaran)
      );
      if ($otras !== []) {
        throw new \RuntimeException('La mesa ya tiene otra cuenta abierta', 409);
      }

      $doc = $this->documentoAbierto($empresa, $tipo, $albaran);
      if ($doc === null) {
        throw new \RuntimeException('El ticket no existe o ya no está abierto', 409);
      }
      if ($doc['puesto'] !== $puesto) {
        throw new \RuntimeException('El ticket pertenece a otro puesto', 409);
      }
      if (!in_array($doc['mesa'], [0, $mesa], true)) {
        throw new \RuntimeException('El ticket ya está asignado a otra mesa', 409);
      }

      $this->pdo->prepare(
        'UPDATE AlbaranesVentasCab SET Mesa = :mesa, Cubiertos = :cubiertos
         WHERE Empresa = :empresa AND Tipo = :tipo AND Albaran = :albaran'
      )->execute([
        'mesa' => $mesa,
        'cubiertos' => $comensales,
        'empresa' => $empresa,
        'tipo' => $tipo,
        'albaran' => $albaran,
      ]);
      $this->pdo->commit();
    } catch (\Throwable $e) {
      $this->pdo->rollBack();
      throw $e;
    }

    return ['mesa' => $mesa, 'tipo' => $tipo, 'albaran' => $albaran, 'comensales' => $comensales];
  }

  /**
   * Libera una mesa cuyo ticket abierto no tiene líneas (p. ej. el camarero se ha equivocado de mesa).
   * El ticket vacío se borra: si no, queda como albarán abierto sin mesa.
   */
  public function liberarTicket(string $empresa, string $tipo, int $albaran, string $puesto): void
  {
    $empresa = $this->empresa($empresa);
    $this->asegurarActivo($empresa);

    $this->pdo->beginTransaction();
    try {
      $doc = $this->documentoAbierto($empresa, $tipo, $albaran);
      // Cualquier terminal puede liberar la mesa; el uso exclusivo lo controla el bloqueo de la cuenta.
      if ($doc === null) {
        throw new \RuntimeException('El ticket no existe o ya no está abierto', 409);
      }
      if ($doc['lineas'] > 0) {
        throw new \RuntimeException('Solo se puede liberar una mesa sin productos', 409);
      }
      // Los mensajes del ticket («ENTRANTES») no son productos: se descartan con la cuenta vacía.
      $this->pdo->prepare(
        "DELETE FROM AlbaranesVentasLin
         WHERE Empresa = :empresa AND Tipo = :tipo AND Albaran = :albaran
           AND UPPER(TRIM(IFNULL(Articulo, ''))) = 'NO'"
      )->execute(['empresa' => $empresa, 'tipo' => $tipo, 'albaran' => $albaran]);
      $this->pdo->prepare(
        'DELETE FROM AlbaranesVentasCab
         WHERE Empresa = :empresa AND Tipo = :tipo AND Albaran = :albaran
           AND NOT EXISTS (SELECT 1 FROM AlbaranesVentasLin l
                            WHERE l.Empresa = AlbaranesVentasCab.Empresa
                              AND l.Tipo = AlbaranesVentasCab.Tipo
                              AND l.Albaran = AlbaranesVentasCab.Albaran)'
      )->execute(['empresa' => $empresa, 'tipo' => $tipo, 'albaran' => $albaran]);
      $this->pdo->commit();
    } catch (\Throwable $e) {
      $this->pdo->rollBack();
      throw $e;
    }
  }

  /** @return list<array<string, mixed>> */
  private function cuentasAbiertas(string $empresa, ?int $mesa): array
  {
    $sql = "SELECT c.Mesa, c.Tipo, c.Albaran, RTRIM(IFNULL(c.Puesto, '')) AS Puesto, c.Fecha,
              c.Cubiertos, c.Cliente, c.RazonSocial, c.Importe,
              (SELECT COUNT(*) FROM AlbaranesVentasLin l
                WHERE l.Empresa = c.Empresa AND l.Tipo = c.Tipo AND l.Albaran = c.Albaran
                  AND UPPER(TRIM(IFNULL(l.Articulo, ''))) <> 'NO') AS Lineas
       FROM AlbaranesVentasCab c
       WHERE c.Empresa = :empresa
         AND c.Tipo = 'A'
         AND c.Mesa > 0
         AND UPPER(TRIM(IFNULL(c.FacturaTipo, ''))) = 'R'
         AND UPPER(TRIM(IFNULL(c.Estado, ''))) = 'B'
         AND IFNULL(c.Factura, 0) = 0
         AND IFNULL(c.Sesion, 0) = 0";
    $params = ['empresa' => $empresa];
    if ($mesa !== null) {
      $sql .= ' AND c.Mesa = :mesa';
      $params['mesa'] = $mesa;
    }
    $sql .= ' ORDER BY c.Mesa, c.Albaran';

    $out = [];
    foreach ($this->filas($sql, $params) as $r) {
      $out[] = [
        'mesa' => (int) $r['Mesa'],
        'tipo' => trim((string) $r['Tipo']),
        'albaran' => (int) $r['Albaran'],
        'puesto' => trim((string) $r['Puesto']),
        'fecha' => $r['Fecha'],
        'comensales' => (int) ($r['Cubiertos'] ?? 0),
        'cliente' => trim((string) ($r['Cliente'] ?? '')),
        'razonSocial' => trim((string) ($r['RazonSocial'] ?? '')),
        'importe' => round((float) ($r['Importe'] ?? 0), 2),
        'lineas' => (int) $r['Lineas'],
      ];
    }
    return $out;
  }

  /** @return array{puesto: string, mesa: int, lineas: int}|null */
  private function documentoAbierto(string $empresa, string $tipo, int $albaran): ?array
  {
    $st = $this->pdo->prepare(
      "SELECT RTRIM(IFNULL(c.Puesto, '')) AS Puesto, IFNULL(c.Mesa, 0) AS Mesa,
              (SELECT COUNT(*) FROM AlbaranesVentasLin l
                WHERE l.Empresa = c.Empresa AND l.Tipo = c.Tipo AND l.Albaran = c.Albaran
                  AND UPPER(TRIM(IFNULL(l.Articulo, ''))) <> 'NO') AS Lineas
       FROM AlbaranesVentasCab c
       WHERE c.Empresa = :empresa AND c.Tipo = :tipo AND c.Albaran = :albaran
         AND UPPER(TRIM(IFNULL(c.FacturaTipo, ''))) = 'R'
         AND UPPER(TRIM(IFNULL(c.Estado, ''))) = 'B'
         AND IFNULL(c.Factura, 0) = 0
         AND IFNULL(c.Sesion, 0) = 0
         AND IFNULL(c.RebajeStock, 0) = 0
       FOR UPDATE"
    );
    $st->execute(['empresa' => $empresa, 'tipo' => $tipo, 'albaran' => $albaran]);
    $r = $st->fetch(PDO::FETCH_ASSOC);
    if (!$r) {
      return null;
    }
    return [
      'puesto' => trim((string) $r['Puesto']),
      'mesa' => (int) $r['Mesa'],
      'lineas' => (int) $r['Lineas'],
    ];
  }

  /**
   * Cocinas (tabla heredada `cocinas`, global a todas las tiendas).
   * @return list<array<string, mixed>>
   */
  public function listarCocinas(string $empresa): array
  {
    $empresa = $this->empresa($empresa);
    $this->asegurarActivo($empresa);
    return array_map(fn (array $r): array => $this->cocinaDesdeFila($r), $this->filas(
      'SELECT Codigo, Descripcion, Nombre, NombreImpresora2, LineasDeSalto, CortePorPlato
       FROM Cocinas ORDER BY Codigo',
      []
    ));
  }

  /** @return array<string, mixed> */
  public function guardarCocina(string $empresa, ?int $codigo, array $datos): array
  {
    $empresa = $this->empresa($empresa);
    $this->asegurarActivo($empresa);
    $descripcion = $this->texto($datos['descripcion'] ?? '', 50, 'Descripción');
    $impresora = $this->texto($datos['impresora'] ?? '', 30, 'Impresora', true);
    $impresora2 = $this->texto($datos['impresora2'] ?? '', 30, 'Impresora 2', true);
    $lineasSalto = $this->entero($datos['lineasSalto'] ?? 0, 0, 99, 'Líneas de salto');
    $cortePorPlato = !empty($datos['cortePorPlato']) ? 1 : 0;

    if ($codigo === null) {
      $st = $this->pdo->query('SELECT COALESCE(MAX(Codigo), 0) + 1 FROM Cocinas');
      $codigo = (int) $st->fetchColumn();
    }
    if ($codigo < 1 || $codigo > 999) {
      throw new \InvalidArgumentException('Código de cocina no válido (1-999)');
    }

    $this->pdo->prepare(
      'INSERT INTO Cocinas (Codigo, Descripcion, Nombre, NombreImpresora2, LineasDeSalto, CortePorPlato)
       VALUES (:codigo, :descripcion, :impresora, :impresora2, :lineas, :corte)
       ON DUPLICATE KEY UPDATE Descripcion = VALUES(Descripcion), Nombre = VALUES(Nombre),
         NombreImpresora2 = VALUES(NombreImpresora2), LineasDeSalto = VALUES(LineasDeSalto),
         CortePorPlato = VALUES(CortePorPlato)'
    )->execute([
      'codigo' => $codigo,
      'descripcion' => $descripcion,
      'impresora' => $impresora,
      'impresora2' => $impresora2,
      'lineas' => $lineasSalto,
      'corte' => $cortePorPlato,
    ]);

    return [
      'codigo' => $codigo,
      'descripcion' => $descripcion,
      'impresora' => $impresora,
      'impresora2' => $impresora2,
      'lineasSalto' => $lineasSalto,
      'cortePorPlato' => $cortePorPlato === 1,
    ];
  }

  public function eliminarCocina(string $empresa, int $codigo): void
  {
    $empresa = $this->empresa($empresa);
    $this->asegurarActivo($empresa);
    $st = $this->pdo->prepare(
      'SELECT COUNT(*) FROM Articulos WHERE Cocina = :c OR Cocina2 = :c'
    );
    $st->execute(['c' => $codigo]);
    if ((int) $st->fetchColumn() > 0) {
      throw new \RuntimeException('Hay artículos asignados a esta cocina. Cámbielos antes.', 409);
    }
    $this->pdo->prepare('DELETE FROM Cocinas WHERE Codigo = :c')->execute(['c' => $codigo]);
  }

  /** @param array<string, mixed> $r @return array<string, mixed> */
  private function cocinaDesdeFila(array $r): array
  {
    return [
      'codigo' => (int) $r['Codigo'],
      'descripcion' => trim((string) ($r['Descripcion'] ?? '')),
      'impresora' => trim((string) ($r['Nombre'] ?? '')),
      'impresora2' => trim((string) ($r['NombreImpresora2'] ?? '')),
      'lineasSalto' => (int) ($r['LineasDeSalto'] ?? 0),
      'cortePorPlato' => (int) ($r['CortePorPlato'] ?? 0) === 1,
    ];
  }

  /**
   * Artículos para asignarles cocina (búsqueda por código o descripción).
   * @return list<array<string, mixed>>
   */
  public function buscarArticulosCocina(string $empresa, string $q): array
  {
    $empresa = $this->empresa($empresa);
    $this->asegurarActivo($empresa);
    $q = trim($q);
    if (mb_strlen($q) > 50) {
      throw new \InvalidArgumentException('Búsqueda demasiado larga');
    }
    // Sin texto se listan los primeros artículos (por descripción, hasta 1000): la matriz ordena y filtra en pantalla.
    $filtro = $q === '' ? '1 = 1' : 'a.Codigo LIKE :codigo OR a.Descripcion LIKE :descripcion';
    $filas = $this->filas(
      "SELECT RTRIM(a.Codigo) AS Codigo, RTRIM(IFNULL(a.Descripcion, '')) AS Descripcion,
              RTRIM(IFNULL(a.Familia, '')) AS Familia, RTRIM(IFNULL(f.Descripcion, '')) AS FamiliaDescripcion,
              RTRIM(IFNULL(a.Subfamilia, '')) AS Subfamilia, RTRIM(IFNULL(s.[Descripción], '')) AS SubfamiliaDescripcion,
              IFNULL(a.Cocina, 0) AS Cocina, IFNULL(a.Cocina2, 0) AS Cocina2
       FROM Articulos a
       LEFT JOIN Familias f ON RTRIM(f.Codigo) = RTRIM(a.Familia)
       LEFT JOIN Subfamilias s ON RTRIM(s.Familia) = RTRIM(a.Familia) AND RTRIM(s.Subfamilia) = RTRIM(a.Subfamilia)
       WHERE {$filtro}
       ORDER BY a.Descripcion
       LIMIT 1000",
      $q === '' ? [] : ['codigo' => '%' . $q . '%', 'descripcion' => '%' . $q . '%']
    );
    return array_map(fn (array $r): array => [
      'codigo' => (string) $r['Codigo'],
      'descripcion' => (string) $r['Descripcion'],
      'familia' => (string) $r['Familia'],
      'familiaDescripcion' => (string) $r['FamiliaDescripcion'],
      'subfamilia' => (string) $r['Subfamilia'],
      'subfamiliaDescripcion' => (string) $r['SubfamiliaDescripcion'],
      'cocina' => (int) $r['Cocina'],
      'cocina2' => (int) $r['Cocina2'],
    ], $filas);
  }

  /** Asigna cocina principal y secundaria a un artículo. 0 = sin cocina. */
  public function guardarCocinasArticulo(string $empresa, string $codigo, int $cocina, int $cocina2): array
  {
    $empresa = $this->empresa($empresa);
    $this->asegurarActivo($empresa);
    $codigo = $this->texto($codigo, 18, 'Artículo');
    if ($cocina2 !== 0 && $cocina2 === $cocina) {
      throw new \InvalidArgumentException('La cocina secundaria debe ser distinta de la principal');
    }
    $st = $this->pdo->prepare('SELECT COUNT(*) FROM Articulos WHERE Codigo = :codigo');
    $st->execute(['codigo' => $codigo]);
    if ((int) $st->fetchColumn() === 0) {
      throw new \RuntimeException('Artículo no encontrado', 404);
    }
    $this->exigirCocina($cocina, 'Cocina');
    $this->exigirCocina($cocina2, 'Cocina secundaria');
    $this->pdo->prepare('UPDATE Articulos SET Cocina = :c1, Cocina2 = :c2 WHERE Codigo = :codigo')
      ->execute(['c1' => $cocina, 'c2' => $cocina2, 'codigo' => $codigo]);
    return ['codigo' => $codigo, 'cocina' => $cocina, 'cocina2' => $cocina2];
  }

  /** Impresoras de cocina de un puesto (una fila por cocina). */
  public function impresorasCocinaPuesto(string $empresa, string $puesto): array
  {
    $empresa = $this->empresa($empresa);
    $this->asegurarActivo($empresa);
    $puesto = $this->texto($puesto, 2, 'Puesto');
    return array_map(fn (array $r): array => [
      'cocina' => (int) $r['Codigo'],
      'descripcion' => trim((string) $r['Descripcion']),
      'impresora' => trim((string) $r['Impresora']),
      'impresora2' => trim((string) $r['Impresora2']),
    ], $this->filas(
      "SELECT c.Codigo, IFNULL(c.Descripcion, '') AS Descripcion,
              IFNULL(i.Impresora, '') AS Impresora, IFNULL(i.Impresora2, '') AS Impresora2
       FROM Cocinas c
       LEFT JOIN ImpresorasCocinaPuesto i
         ON i.Cocina = c.Codigo AND i.Puesto = :puesto AND i.CentroProduccion = ''
       ORDER BY c.Codigo",
      ['puesto' => $puesto]
    ));
  }

  /** @param array<string, mixed> $datos */
  public function guardarImpresorasCocinaPuesto(string $empresa, string $puesto, int $cocina, array $datos): array
  {
    $empresa = $this->empresa($empresa);
    $this->asegurarActivo($empresa);
    $puesto = $this->texto($puesto, 2, 'Puesto');
    $this->exigirCocina($cocina, 'Cocina');
    $impresora = $this->texto($datos['impresora'] ?? '', 30, 'Impresora', true);
    $impresora2 = $this->texto($datos['impresora2'] ?? '', 30, 'Impresora 2', true);

    if ($impresora === '' && $impresora2 === '') {
      $this->pdo->prepare(
        "DELETE FROM ImpresorasCocinaPuesto WHERE Puesto = :puesto AND CentroProduccion = '' AND Cocina = :cocina"
      )->execute(['puesto' => $puesto, 'cocina' => $cocina]);
    } else {
      $this->pdo->prepare(
        "INSERT INTO ImpresorasCocinaPuesto (Puesto, CentroProduccion, Cocina, Impresora, Impresora2)
         VALUES (:puesto, '', :cocina, :impresora, :impresora2)
         ON DUPLICATE KEY UPDATE Impresora = VALUES(Impresora), Impresora2 = VALUES(Impresora2)"
      )->execute(['puesto' => $puesto, 'cocina' => $cocina, 'impresora' => $impresora, 'impresora2' => $impresora2]);
    }
    return ['puesto' => $puesto, 'cocina' => $cocina, 'impresora' => $impresora, 'impresora2' => $impresora2];
  }

  /**
   * Envía a cocina las líneas de la cuenta que aún no se han enviado.
   * Cada línea va a la cocina principal y, si existe, a la secundaria del artículo.
   * Las líneas sin cocina no se marcan: quedan pendientes hasta que se les asigne una.
   *
   * Con `$soloSiHay` (lo usa «Guardar») no es un error que no haya nada que enviar: se devuelve
   * un resultado vacío y la cuenta se guarda sin más. Dos terminales a la vez no duplican la
   * comanda: la cabecera se bloquea y cada línea enviada se marca antes de soltar el bloqueo.
   *
   * @return array<string, mixed>
   */
  public function enviarComanda(string $empresa, string $tipo, int $albaran, string $puesto, bool $soloSiHay = false): array
  {
    $empresa = $this->empresa($empresa);
    $this->asegurarActivo($empresa);
    $tipo = strtoupper(trim($tipo));
    return $this->transaccion(function () use ($empresa, $tipo, $albaran, $puesto, $soloSiHay): array {
      $cuenta = $this->documentoAbierto($empresa, $tipo, $albaran);
      if ($cuenta === null) {
        throw new \RuntimeException('La cuenta no está abierta', 409);
      }
      $vacio = ['comandas' => [], 'impresiones' => 0, 'sinImpresora' => [], 'sinCocina' => []];
      $puestoOrigen = trim($puesto) !== '' ? trim($puesto) : $cuenta['puesto'];

      $lineas = $this->filas(
        "SELECT l.NroLin, RTRIM(l.Articulo) AS Articulo, RTRIM(IFNULL(l.Descripcion, '')) AS Descripcion,
                l.Cantidad, RTRIM(IFNULL(l.Anotacion, '')) AS Anotacion, l.Comensal,
                COALESCE(NULLIF(a.Cocina, 0), NULLIF(l.Cocina, 0), 0) AS Cocina,
                COALESCE(NULLIF(a.Cocina2, 0), NULLIF(l.Cocina2, 0), 0) AS Cocina2
         FROM AlbaranesVentasLin l
         LEFT JOIN Articulos a ON a.Codigo = l.Articulo
         WHERE l.Empresa = :empresa AND l.Tipo = :tipo AND l.Albaran = :albaran
           AND IFNULL(l.ImpresaCocina, 0) = 0
           AND TRIM(IFNULL(l.Articulo, '')) <> ''
           AND (IFNULL(l.Cantidad, 0) <> 0 OR UPPER(TRIM(l.Articulo)) = 'NO')
         ORDER BY l.NroLin",
        ['empresa' => $empresa, 'tipo' => $tipo, 'albaran' => $albaran]
      );
      // Los mensajes del ticket solos (sin productos detrás) no son nada que enviar.
      $hayProductos = false;
      foreach ($lineas as $l) {
        if (!$this->esMensajeCuenta($l)) {
          $hayProductos = true;
          break;
        }
      }
      if (!$hayProductos) {
        if ($soloSiHay) {
          return $vacio;
        }
        throw new \RuntimeException('No hay líneas nuevas para enviar a cocina', 409);
      }

      $porCocina = [];
      $productosPorCocina = [];
      $marcar = [];
      $sinCocina = [];
      // Apartados del ticket: cada producto va bajo el último mensaje del ticket. Si un mismo apartado aparece
      // varias veces (ENTRANTES, PRIMEROS, ENTRANTES…), sus productos se agrupan juntos bajo una sola cabecera.
      $claveActual = '';
      $cabeceras = [];   // clave => línea del mensaje (la primera vez que aparece)
      $nroMensajes = []; // clave => NroLin de cada mensaje con esa clave
      $buckets = [];     // cocina => clave => líneas de producto
      $ordenClaves = []; // cocina => claves en orden de aparición
      foreach ($lineas as $l) {
        if ($this->esMensajeCuenta($l)) {
          $claveActual = $this->claveApartado($l);
          $cabeceras[$claveActual] ??= $l;
          $nroMensajes[$claveActual][] = (int) $l['NroLin'];
          continue;
        }
        $destinos = array_values(array_unique(array_filter(
          [(int) $l['Cocina'], (int) $l['Cocina2']],
          fn (int $c): bool => $c > 0
        )));
        if ($destinos === []) {
          $sinCocina[] = ['nroLin' => (int) $l['NroLin'], 'articulo' => (string) $l['Articulo'], 'descripcion' => (string) $l['Descripcion']];
          continue;
        }
        foreach ($destinos as $c) {
          if (!isset($buckets[$c][$claveActual])) {
            $buckets[$c][$claveActual] = [];
            $ordenClaves[$c][] = $claveActual;
          }
          $buckets[$c][$claveActual][] = $l;
          $productosPorCocina[$c] = ($productosPorCocina[$c] ?? 0) + 1;
          $marcar[] = (int) $l['NroLin'];
        }
      }

      // Cada cocina recibe cada apartado una vez, con todos sus productos, en el orden de aparición.
      foreach ($buckets as $c => $porClave) {
        foreach ($ordenClaves[$c] as $clave) {
          if ($clave !== '' && isset($cabeceras[$clave])) {
            $porCocina[$c][] = $cabeceras[$clave];
            $marcar = array_merge($marcar, $nroMensajes[$clave]);
          }
          foreach ($porClave[$clave] as $l) {
            $porCocina[$c][] = $l;
          }
        }
      }
      $marcar = array_values(array_unique($marcar));

      if ($porCocina === []) {
        if ($soloSiHay) {
          // Ningún artículo nuevo tiene cocina: no se envía nada, pero se avisa de cuáles quedan fuera.
          return ['comandas' => [], 'impresiones' => 0, 'sinImpresora' => [], 'sinCocina' => $sinCocina];
        }
        throw new \InvalidArgumentException(
          'Ningún artículo tiene cocina asignada: ' . implode(', ', array_column($sinCocina, 'descripcion'))
        );
      }

      $nombres = $this->nombresCocinas(array_keys($porCocina));
      $comandas = [];
      $sinImpresora = [];
      $impresiones = 0;

      foreach ($porCocina as $cocina => $grupo) {
        $st = $this->pdo->prepare(
          "INSERT INTO RestComandas (Empresa, Cocina, Tipo, Mesa, Albaran, Puesto, Mensaje, Estado)
           VALUES (:empresa, :cocina, 'producto', :mesa, :albaran, :puesto, '', 'pendiente')"
        );
        $st->execute([
          'empresa' => $empresa,
          'cocina' => $cocina,
          'mesa' => $cuenta['mesa'] ?: null,
          'albaran' => $albaran,
          'puesto' => $cuenta['puesto'],
        ]);
        $comandaId = (int) $this->pdo->lastInsertId();

        $ins = $this->pdo->prepare(
          'INSERT INTO RestComandaLineas (ComandaId, NroLin, Articulo, Descripcion, Cantidad, Anotacion, Comensal)
           VALUES (:id, :nro, :articulo, :descripcion, :cantidad, :anotacion, :comensal)'
        );
        foreach ($grupo as $l) {
          $ins->execute([
            'id' => $comandaId,
            'nro' => (int) $l['NroLin'],
            'articulo' => (string) $l['Articulo'],
            'descripcion' => mb_substr((string) $l['Descripcion'], 0, 100),
            'cantidad' => (float) $l['Cantidad'],
            'anotacion' => mb_substr((string) ($l['Anotacion'] ?? ''), 0, 80),
            'comensal' => $this->comensalDeLinea($l),
          ]);
        }

        $texto = $this->textoComanda('COMANDA', $nombres[$cocina] ?? ('Cocina ' . $cocina), $cuenta['mesa'], $albaran, $cuenta['puesto'], $grupo, '');
        $destinos = $this->destinosImpresion($cocina, $puestoOrigen);
        if ($destinos === []) {
          $sinImpresora[] = $nombres[$cocina] ?? ('Cocina ' . $cocina);
        }
        foreach ($destinos as $d) {
          $this->encolar($empresa, $d['puesto'], $d['impresora'], 'comanda', $comandaId, $texto);
          $impresiones++;
        }

        $comandas[] = [
          'id' => $comandaId,
          'cocina' => $cocina,
          'cocinaDescripcion' => $nombres[$cocina] ?? ('Cocina ' . $cocina),
          'lineas' => $productosPorCocina[$cocina] ?? count($grupo),
        ];
      }

      if ($marcar !== []) {
        $this->pdo->prepare(
          'UPDATE AlbaranesVentasLin SET ImpresaCocina = 1
           WHERE Empresa = :empresa AND Tipo = :tipo AND Albaran = :albaran AND NroLin IN (' . implode(',', array_map('intval', $marcar)) . ')'
        )->execute(['empresa' => $empresa, 'tipo' => $tipo, 'albaran' => $albaran]);
      }

      return [
        'comandas' => $comandas,
        'impresiones' => $impresiones,
        'sinImpresora' => array_values(array_unique($sinImpresora)),
        'sinCocina' => $sinCocina,
      ];
    });
  }

  /**
   * Anula en cocina unidades de una línea que ya se envió: una comanda «ANULACION» a las mismas cocinas
   * del artículo, con las unidades que se quitan. La línea debe seguir en la cuenta; si nunca fue a
   * cocina no hay nada que anular y no se envía nada.
   * @return array<string, mixed>
   */
  public function anularEnCocina(string $empresa, string $tipo, int $albaran, string $puesto, int $nroLin, float $cantidad): array
  {
    return $this->anularLineasEnCocina($empresa, $tipo, $albaran, $puesto, [['nroLin' => $nroLin, 'cantidad' => $cantidad]]);
  }

  /**
   * Anula en cocina varias líneas de golpe («Anular todo»). Se agrupan por cocina: sale un solo ticket
   * «ANULACION» por cocina con todas sus líneas, no uno por línea. Las líneas que nunca fueron a cocina
   * se ignoran; una línea que ya no está en la cuenta da error (409) y no se envía nada.
   * @param list<array{nroLin: int|string, cantidad: float|int|string}> $peticiones
   * @return array<string, mixed>
   */
  public function anularLineasEnCocina(string $empresa, string $tipo, int $albaran, string $puesto, array $peticiones): array
  {
    $empresa = $this->empresa($empresa);
    $this->asegurarActivo($empresa);
    $tipo = strtoupper(trim($tipo));

    return $this->transaccion(function () use ($empresa, $tipo, $albaran, $puesto, $peticiones): array {
      $cuenta = $this->documentoAbierto($empresa, $tipo, $albaran);
      if ($cuenta === null) {
        throw new \RuntimeException('La cuenta no está abierta', 409);
      }
      $vacio = ['comandas' => [], 'impresiones' => 0, 'sinImpresora' => [], 'sinCocina' => []];

      $st = $this->pdo->prepare(
        "SELECT l.NroLin, RTRIM(l.Articulo) AS Articulo, RTRIM(IFNULL(l.Descripcion, '')) AS Descripcion,
                l.Cantidad, IFNULL(l.ImpresaCocina, 0) AS ImpresaCocina, l.Comensal,
                COALESCE(NULLIF(a.Cocina, 0), NULLIF(l.Cocina, 0), 0) AS Cocina,
                COALESCE(NULLIF(a.Cocina2, 0), NULLIF(l.Cocina2, 0), 0) AS Cocina2
         FROM AlbaranesVentasLin l
         LEFT JOIN Articulos a ON a.Codigo = l.Articulo
         WHERE l.Empresa = :empresa AND l.Tipo = :tipo AND l.Albaran = :albaran AND l.NroLin = :nro"
      );

      // Por cocina: las líneas (con las unidades que se anulan) que van en su ticket.
      $porCocina = [];
      $yaVista = [];
      foreach ($peticiones as $p) {
        $nroLin = (int) ($p['nroLin'] ?? 0);
        $cantidad = (float) ($p['cantidad'] ?? 0);
        if (isset($yaVista[$nroLin])) {
          continue;
        }
        $yaVista[$nroLin] = true;

        $st->execute(['empresa' => $empresa, 'tipo' => $tipo, 'albaran' => $albaran, 'nro' => $nroLin]);
        $l = $st->fetch(\PDO::FETCH_ASSOC);
        if ($l === false) {
          throw new \RuntimeException('La línea ya no está en la cuenta', 409);
        }
        if ((int) $l['ImpresaCocina'] !== 1) {
          continue;
        }

        // No se puede anular más de lo que hay en la línea.
        $unidades = min(abs($cantidad), abs((float) $l['Cantidad']));
        if ($unidades <= 0) {
          continue;
        }

        $destinos = array_values(array_unique(array_filter(
          [(int) $l['Cocina'], (int) $l['Cocina2']],
          fn (int $c): bool => $c > 0
        )));
        foreach ($destinos as $cocina) {
          $porCocina[$cocina][] = ['fila' => $l, 'nroLin' => $nroLin, 'unidades' => $unidades];
        }
      }
      if ($porCocina === []) {
        return $vacio;
      }
      ksort($porCocina);

      $puestoOrigen = trim($puesto) !== '' ? trim($puesto) : $cuenta['puesto'];
      $nombres = $this->nombresCocinas(array_keys($porCocina));
      $comandas = [];
      $sinImpresora = [];
      $impresiones = 0;

      foreach ($porCocina as $cocina => $items) {
        $this->pdo->prepare(
          "INSERT INTO RestComandas (Empresa, Cocina, Tipo, Mesa, Albaran, Puesto, Mensaje, Estado)
           VALUES (:empresa, :cocina, 'anulacion', :mesa, :albaran, :puesto, '', 'pendiente')"
        )->execute([
          'empresa' => $empresa,
          'cocina' => $cocina,
          'mesa' => $cuenta['mesa'] ?: null,
          'albaran' => $albaran,
          'puesto' => $cuenta['puesto'],
        ]);
        $comandaId = (int) $this->pdo->lastInsertId();

        $ins = $this->pdo->prepare(
          'INSERT INTO RestComandaLineas (ComandaId, NroLin, Articulo, Descripcion, Cantidad, Anotacion, Comensal)
           VALUES (:id, :nro, :articulo, :descripcion, :cantidad, :anotacion, :comensal)'
        );
        $lineasTexto = [];
        foreach ($items as $it) {
          $l = $it['fila'];
          $comensal = $this->comensalDeLinea($l);
          $ins->execute([
            'id' => $comandaId,
            'nro' => $it['nroLin'],
            'articulo' => (string) $l['Articulo'],
            'descripcion' => mb_substr((string) $l['Descripcion'], 0, 100),
            'cantidad' => $it['unidades'],
            'anotacion' => '',
            'comensal' => $comensal,
          ]);
          $lineasTexto[] = ['Cantidad' => $it['unidades'], 'Descripcion' => (string) $l['Descripcion'], 'Anotacion' => '', 'Comensal' => $comensal];
        }

        $nombre = $nombres[$cocina] ?? ('Cocina ' . $cocina);
        $texto = $this->textoComanda('ANULACION', $nombre, $cuenta['mesa'], $albaran, $cuenta['puesto'], $lineasTexto, '');
        $destinosImpresion = $this->destinosImpresion($cocina, $puestoOrigen);
        if ($destinosImpresion === []) {
          $sinImpresora[] = $nombre;
        }
        foreach ($destinosImpresion as $d) {
          $this->encolar($empresa, $d['puesto'], $d['impresora'], 'comanda', $comandaId, $texto);
          $impresiones++;
        }
        $comandas[] = ['id' => $comandaId, 'cocina' => $cocina, 'cocinaDescripcion' => $nombre, 'lineas' => count($items)];
      }

      return [
        'comandas' => $comandas,
        'impresiones' => $impresiones,
        'sinImpresora' => array_values(array_unique($sinImpresora)),
        'sinCocina' => [],
      ];
    });
  }
  /**
   * Mensaje libre de la mesa a una, varias o todas las cocinas.
   * @param int|list<int|string> $cocinas Código de cocina, lista de códigos, o 0 / lista vacía para todas.
   * @return array<string, mixed>
   */
  public function enviarMensaje(string $empresa, string $tipo, int $albaran, string $puesto, $cocinas, string $texto): array
  {
    $empresa = $this->empresa($empresa);
    $this->asegurarActivo($empresa);
    $tipo = strtoupper(trim($tipo));
    $texto = $this->texto($texto, 200, 'Mensaje');
    // Sin cocina elegida (0 o lista vacía) el mensaje va a todas.
    $elegidas = array_values(array_unique(array_filter(
      array_map('intval', is_array($cocinas) ? $cocinas : [$cocinas]),
      fn (int $c): bool => $c > 0
    )));
    return $this->transaccion(function () use ($empresa, $tipo, $albaran, $puesto, $elegidas, $texto): array {
      $cuenta = $this->documentoAbierto($empresa, $tipo, $albaran);
      if ($cuenta === null) {
        throw new \RuntimeException('La cuenta no está abierta', 409);
      }
      $puestoOrigen = trim($puesto) !== '' ? trim($puesto) : $cuenta['puesto'];
      foreach ($elegidas as $c) {
        $this->exigirCocina($c, 'Cocina');
      }
      $nombres = $this->nombresCocinas([]);
      $destinos = $elegidas !== [] ? $elegidas : array_keys($nombres);
      if ($destinos === []) {
        throw new \RuntimeException('No hay cocinas configuradas', 409);
      }
      $envios = [];
      $impresiones = 0;
      $sinImpresora = [];
      foreach ($destinos as $c) {
        $c = (int) $c;
        $this->pdo->prepare(
          "INSERT INTO RestComandas (Empresa, Cocina, Tipo, Mesa, Albaran, Puesto, Mensaje, Estado)
           VALUES (:empresa, :cocina, 'mensaje', :mesa, :albaran, :puesto, :mensaje, 'pendiente')"
        )->execute([
          'empresa' => $empresa,
          'cocina' => $c,
          'mesa' => $cuenta['mesa'] ?: null,
          'albaran' => $albaran,
          'puesto' => $cuenta['puesto'],
          'mensaje' => $texto,
        ]);
        $id = (int) $this->pdo->lastInsertId();
        $nombre = $nombres[$c] ?? ('Cocina ' . $c);
        $impre = $this->textoComanda('MENSAJE', $nombre, $cuenta['mesa'], $albaran, $cuenta['puesto'], [], $texto);
        $dest = $this->destinosImpresion($c, $puestoOrigen);
        if ($dest === []) {
          $sinImpresora[] = $nombre;
        }
        foreach ($dest as $d) {
          $this->encolar($empresa, $d['puesto'], $d['impresora'], 'mensaje', $id, $impre);
          $impresiones++;
        }
        $envios[] = ['id' => $id, 'cocina' => $c, 'cocinaDescripcion' => $nombre];
      }
      return ['envios' => $envios, 'impresiones' => $impresiones, 'sinImpresora' => array_values(array_unique($sinImpresora))];
    });
  }

  /** Mensajes predefinidos reutilizables. @return list<array<string, mixed>> */
  public function listarMensajes(string $empresa, string $tipo = ''): array
  {
    $empresa = $this->empresa($empresa);
    $this->asegurarActivo($empresa);
    $tipo = trim($tipo);
    $sql = 'SELECT Id, Texto, Tipo FROM RestMensajes WHERE Empresa = :empresa AND Activo = 1';
    $params = ['empresa' => $empresa];
    if ($tipo !== '') {
      $sql .= ' AND Tipo = :tipo';
      $params['tipo'] = $this->tipoMensaje($tipo);
    }
    // Los apartados se muestran en el orden en que se dieron de alta (ENTRANTES antes que PRIMEROS).
    $orden = $tipo === 'apartado' ? ' ORDER BY Id' : ' ORDER BY Texto';
    return array_map(
      fn (array $r): array => ['id' => (int) $r['Id'], 'texto' => (string) $r['Texto'], 'tipo' => (string) $r['Tipo']],
      $this->filas($sql . $orden, $params)
    );
  }

  /** @return array<string, mixed> */
  public function crearMensaje(string $empresa, string $texto, string $tipo = 'mesa'): array
  {
    $empresa = $this->empresa($empresa);
    $this->asegurarActivo($empresa);
    $tipo = $this->tipoMensaje($tipo);
    // La nota de un producto cabe en AlbaranesVentasLin.Anotacion (80 caracteres).
    // La nota de un producto cabe en AlbaranesVentasLin.Anotacion (80); un apartado, en Descripcion (50).
    $largo = match ($tipo) {
      'producto' => 80,
      'apartado' => 50,
      default => 200,
    };
    $texto = $this->texto($texto, $largo, 'Mensaje');
    $this->pdo->prepare('INSERT INTO RestMensajes (Empresa, Texto, Activo, Tipo) VALUES (:empresa, :texto, 1, :tipo)')
      ->execute(['empresa' => $empresa, 'texto' => $texto, 'tipo' => $tipo]);
    return ['id' => (int) $this->pdo->lastInsertId(), 'texto' => $texto, 'tipo' => $tipo];
  }

  private function tipoMensaje(string $tipo): string
  {
    $tipo = strtolower(trim($tipo));
    if ($tipo === '') {
      return 'mesa';
    }
    if (!in_array($tipo, ['mesa', 'producto', 'apartado'], true)) {
      throw new \InvalidArgumentException('Tipo de mensaje no válido');
    }
    return $tipo;
  }

  public function eliminarMensaje(string $empresa, int $id): void
  {
    $empresa = $this->empresa($empresa);
    $this->asegurarActivo($empresa);
    $this->pdo->prepare('UPDATE RestMensajes SET Activo = 0 WHERE Id = :id AND Empresa = :empresa')
      ->execute(['id' => $id, 'empresa' => $empresa]);
  }

  /** Segundos que dura la concesión de una cuenta sin renovarse. */
  private const BLOQUEO_SEGUNDOS = 45;

  /**
   * Reserva la cuenta para un terminal (`$sesion` identifica el dispositivo/pestaña, no el puesto:
   * dos aparatos con el mismo puesto también se excluyen). Sirve igual para tomarla que para renovarla.
   * Con `$forzar` se la quita al terminal que la tuviera.
   *
   * @return array<string, mixed>
   * @throws \RuntimeException 409 si otro terminal la está usando
   */
  public function bloquearCuenta(
    string $empresa,
    string $tipo,
    int $albaran,
    string $sesion,
    string $puesto,
    string $usuario,
    bool $forzar = false
  ): array {
    $empresa = $this->empresa($empresa);
    $this->asegurarActivo($empresa);
    $tipo = strtoupper(trim($tipo));
    $sesion = trim($sesion);
    if ($sesion === '') {
      throw new \InvalidArgumentException('Falta el identificador del terminal');
    }
    $datos = [
      'empresa' => $empresa,
      'tipo' => $tipo,
      'albaran' => $albaran,
      'sesion' => mb_substr($sesion, 0, 64),
      'puesto' => mb_substr(trim($puesto), 0, 2),
      'usuario' => mb_substr(trim($usuario), 0, 60),
    ];

    return $this->transaccion(function () use ($datos, $forzar): array {
      // Quita concesiones antiguas de cuentas ya cerradas para que la tabla no crezca.
      $this->pdo->exec('DELETE FROM RestCuentaBloqueos WHERE Latido < NOW() - INTERVAL 1 DAY');

      $alta = $this->pdo->prepare(
        'INSERT IGNORE INTO RestCuentaBloqueos (Empresa, Tipo, Albaran, Sesion, Puesto, Usuario, Latido)
         VALUES (:empresa, :tipo, :albaran, :sesion, :puesto, :usuario, NOW())'
      );
      $alta->execute($datos);
      if ($alta->rowCount() === 1) {
        return ['ok' => true];
      }

      $st = $this->pdo->prepare(
        'SELECT Sesion, Puesto, Usuario, (Latido >= NOW() - INTERVAL ' . self::BLOQUEO_SEGUNDOS . ' SECOND) AS Vigente
         FROM RestCuentaBloqueos WHERE Empresa = :empresa AND Tipo = :tipo AND Albaran = :albaran FOR UPDATE'
      );
      $st->execute(['empresa' => $datos['empresa'], 'tipo' => $datos['tipo'], 'albaran' => $datos['albaran']]);
      $actual = $st->fetch(\PDO::FETCH_ASSOC);
      if ($actual !== false && (int) $actual['Vigente'] === 1 && (string) $actual['Sesion'] !== $datos['sesion'] && !$forzar) {
        $quien = trim((string) $actual['Usuario']);
        $donde = trim((string) $actual['Puesto']);
        throw new \RuntimeException(
          'Esta cuenta la está usando otro terminal'
            . ($donde !== '' ? ' (puesto ' . $donde . ')' : '')
            . ($quien !== '' ? ', usuario ' . $quien : '') . '.',
          409
        );
      }
      $this->pdo->prepare(
        'UPDATE RestCuentaBloqueos
         SET Sesion = :sesion, Latido = NOW(),
             Puesto = IF(:puestoVacio = 1, Puesto, :puesto),
             Usuario = IF(:usuarioVacio = 1, Usuario, :usuario)
         WHERE Empresa = :empresa AND Tipo = :tipo AND Albaran = :albaran'
      )->execute($datos + [
        'puestoVacio' => $datos['puesto'] === '' ? 1 : 0,
        'usuarioVacio' => $datos['usuario'] === '' ? 1 : 0,
      ]);
      return ['ok' => true];
    });
  }

  /** Suelta la cuenta si es de este terminal (si se la quitaron, no hace nada). */
  public function liberarCuenta(string $empresa, string $tipo, int $albaran, string $sesion): void
  {
    $empresa = $this->empresa($empresa);
    $this->asegurarActivo($empresa);
    $this->pdo->prepare(
      'DELETE FROM RestCuentaBloqueos
       WHERE Empresa = :empresa AND Tipo = :tipo AND Albaran = :albaran AND Sesion = :sesion'
    )->execute(['empresa' => $empresa, 'tipo' => strtoupper(trim($tipo)), 'albaran' => $albaran, 'sesion' => trim($sesion)]);
  }

  /**
   * Comprueba que la cuenta sigue reservada por este terminal. Sin `$sesion` no se comprueba
   * (clientes antiguos y scripts). Si la concesión caducó y nadie la tomó, se renueva.
   */
  public function exigirBloqueo(string $empresa, string $tipo, int $albaran, string $sesion): void
  {
    if (trim($sesion) === '') {
      return;
    }
    $this->bloquearCuenta($empresa, $tipo, $albaran, $sesion, '', '');
  }

  /**
   * Comandas abiertas de una cocina (con sus líneas) para la pantalla de cocina.
   * Incluye las servidas durante la última hora para no perderlas de vista al instante.
   * @return list<array<string, mixed>>
   */
  public function comandasCocina(string $empresa, int $cocina): array
  {
    $empresa = $this->empresa($empresa);
    $this->asegurarActivo($empresa);
    $cabs = $this->filas(
      "SELECT c.Id, c.Tipo, c.Mesa, IFNULL(m.Nombre, '') AS MesaNombre, c.Albaran, c.Puesto,
              c.Mensaje, c.Estado, c.Creado, c.Actualizado
       FROM RestComandas c
       LEFT JOIN RestMesas m ON m.Empresa = c.Empresa AND m.Mesa = c.Mesa
       WHERE c.Empresa = :empresa AND c.Cocina = :cocina
         AND (c.Estado <> 'servido' OR c.Actualizado >= NOW() - INTERVAL 1 HOUR)
       ORDER BY c.Creado, c.Id
       LIMIT 200",
      ['empresa' => $empresa, 'cocina' => $cocina]
    );
    if ($cabs === []) {
      return [];
    }
    $ids = array_map(fn (array $r): int => (int) $r['Id'], $cabs);
    $lineas = $this->filas(
      'SELECT ComandaId, NroLin, Articulo, Descripcion, Cantidad, Anotacion, Comensal FROM RestComandaLineas
       WHERE ComandaId IN (' . implode(',', $ids) . ') ORDER BY ComandaId, NroLin',
      []
    );
    $porComanda = [];
    foreach ($lineas as $l) {
      $porComanda[(int) $l['ComandaId']][] = [
        'nroLin' => (int) $l['NroLin'],
        'articulo' => trim((string) $l['Articulo']),
        'descripcion' => trim((string) $l['Descripcion']),
        'cantidad' => (float) $l['Cantidad'],
        'anotacion' => trim((string) ($l['Anotacion'] ?? '')),
        'comensal' => $this->comensalDeLinea($l),
      ];
    }
    return array_map(fn (array $r): array => [
      'id' => (int) $r['Id'],
      'tipo' => (string) $r['Tipo'],
      'mesa' => $r['Mesa'] !== null ? (int) $r['Mesa'] : null,
      'mesaNombre' => trim((string) $r['MesaNombre']),
      'albaran' => $r['Albaran'] !== null ? (int) $r['Albaran'] : null,
      'puesto' => trim((string) $r['Puesto']),
      'mensaje' => trim((string) $r['Mensaje']),
      'estado' => (string) $r['Estado'],
      'creado' => (string) $r['Creado'],
      'actualizado' => (string) $r['Actualizado'],
      'lineas' => $porComanda[(int) $r['Id']] ?? [],
    ], $cabs);
  }

  public function cambiarEstadoComanda(string $empresa, int $id, string $estado): array
  {
    $empresa = $this->empresa($empresa);
    $this->asegurarActivo($empresa);
    if (!in_array($estado, ['pendiente', 'preparando', 'listo', 'servido'], true)) {
      throw new \InvalidArgumentException('Estado no válido');
    }
    $st = $this->pdo->prepare('SELECT COUNT(*) FROM RestComandas WHERE Id = :id AND Empresa = :empresa');
    $st->execute(['id' => $id, 'empresa' => $empresa]);
    if ((int) $st->fetchColumn() === 0) {
      throw new \RuntimeException('Comanda no encontrada', 404);
    }
    $this->pdo->prepare('UPDATE RestComandas SET Estado = :estado, Actualizado = NOW() WHERE Id = :id AND Empresa = :empresa')
      ->execute(['estado' => $estado, 'id' => $id, 'empresa' => $empresa]);
    return ['id' => $id, 'estado' => $estado];
  }

  /**
   * Trabajos pendientes de un puesto. Los consume la app Electron de ese puesto.
   * @return list<array<string, mixed>>
   */
  public function colaPendiente(string $empresa, string $puesto): array
  {
    $empresa = $this->empresa($empresa);
    $this->asegurarActivo($empresa);
    $puesto = $this->texto($puesto, 2, 'Puesto');
    return array_map(fn (array $r): array => [
      'id' => (int) $r['Id'],
      'tipo' => (string) $r['Tipo'],
      'impresora' => (string) $r['Impresora'],
      'texto' => (string) $r['Texto'],
    ], $this->filas(
      "SELECT Id, Tipo, Impresora, Texto FROM RestColaImpresion
       WHERE Empresa = :empresa AND Puesto = :puesto AND Estado = 'pendiente'
       ORDER BY Id LIMIT 20",
      ['empresa' => $empresa, 'puesto' => $puesto]
    ));
  }

  /** Resultado de imprimir un trabajo. Tras 3 fallos queda en error y no se reintenta. */
  public function resultadoCola(string $empresa, int $id, bool $ok, string $error): array
  {
    $empresa = $this->empresa($empresa);
    $this->asegurarActivo($empresa);
    $st = $this->pdo->prepare('SELECT Intentos FROM RestColaImpresion WHERE Id = :id AND Empresa = :empresa');
    $st->execute(['id' => $id, 'empresa' => $empresa]);
    $intentos = $st->fetchColumn();
    if ($intentos === false) {
      throw new \RuntimeException('Trabajo de impresión no encontrado', 404);
    }
    if ($ok) {
      $this->pdo->prepare(
        "UPDATE RestColaImpresion SET Estado = 'impreso', Intentos = Intentos + 1, Error = NULL, Impreso = NOW() WHERE Id = :id"
      )->execute(['id' => $id]);
      return ['id' => $id, 'estado' => 'impreso'];
    }
    $n = (int) $intentos + 1;
    $estado = $n >= 3 ? 'error' : 'pendiente';
    $this->pdo->prepare('UPDATE RestColaImpresion SET Estado = :estado, Intentos = :n, Error = :error WHERE Id = :id')
      ->execute(['estado' => $estado, 'n' => $n, 'error' => mb_substr($error !== '' ? $error : 'Error de impresión', 0, 255), 'id' => $id]);
    return ['id' => $id, 'estado' => $estado];
  }

  /**
   * Destinos de impresión de una cocina: primero las impresoras configuradas por puesto;
   * si no hay ninguna, la impresora global de la cocina en el puesto que envía.
   * @return list<array{puesto: string, impresora: string}>
   */
  private function destinosImpresion(int $cocina, string $puestoOrigen): array
  {
    $destinos = [];
    $vistos = [];
    $add = function (string $puesto, string $impresora) use (&$destinos, &$vistos): void {
      $impresora = trim($impresora);
      $clave = $puesto . '|' . strtolower($impresora);
      if ($impresora === '' || isset($vistos[$clave])) {
        return;
      }
      $vistos[$clave] = true;
      $destinos[] = ['puesto' => $puesto, 'impresora' => $impresora];
    };

    foreach ($this->filas(
      "SELECT RTRIM(Puesto) AS Puesto, RTRIM(IFNULL(Impresora, '')) AS Impresora, RTRIM(IFNULL(Impresora2, '')) AS Impresora2
       FROM ImpresorasCocinaPuesto WHERE Cocina = :cocina AND CentroProduccion = ''",
      ['cocina' => $cocina]
    ) as $r) {
      $add((string) $r['Puesto'], (string) $r['Impresora']);
      $add((string) $r['Puesto'], (string) $r['Impresora2']);
    }
    if ($destinos === []) {
      $st = $this->pdo->prepare('SELECT Nombre, NombreImpresora2 FROM Cocinas WHERE Codigo = :cocina');
      $st->execute(['cocina' => $cocina]);
      $r = $st->fetch(PDO::FETCH_ASSOC);
      if ($r) {
        // Un móvil no tiene impresoras: sale por el puesto físico indicado en su ficha.
        $puestoImpresion = $this->puestoDeImpresion($puestoOrigen);
        $add($puestoImpresion, (string) ($r['Nombre'] ?? ''));
        $add($puestoImpresion, (string) ($r['NombreImpresora2'] ?? ''));
      }
    }
    return $destinos;
  }

  /** Puesto cuyo Electron imprime lo de $puesto (Puestos.PuestoImpresion) o el propio. */
  private function puestoDeImpresion(string $puesto): string
  {
    try {
      $st = $this->pdo->prepare('SELECT RTRIM(IFNULL(PuestoImpresion, \'\')) FROM Puestos WHERE RTRIM(Puesto) = :p');
      $st->execute(['p' => trim($puesto)]);
      $destino = trim((string) ($st->fetchColumn() ?: ''));
      return $destino !== '' ? mb_substr($destino, 0, 2) : $puesto;
    } catch (\Throwable $e) {
      return $puesto;
    }
  }

  private function encolar(string $empresa, string $puesto, string $impresora, string $tipo, int $comandaId, string $texto): void
  {
    $this->pdo->prepare(
      'INSERT INTO RestColaImpresion (Empresa, Puesto, Impresora, Tipo, ComandaId, Texto)
       VALUES (:empresa, :puesto, :impresora, :tipo, :comanda, :texto)'
    )->execute([
      'empresa' => $empresa,
      'puesto' => $puesto,
      'impresora' => mb_substr($impresora, 0, 100),
      'tipo' => $tipo,
      'comanda' => $comandaId,
      'texto' => $texto,
    ]);
  }

  /**
   * Texto de comanda para impresora térmica de 80 mm, con marcas de tamaño (@@DOBLE@@ / @@GRANDE@@)
   * que interpreta Electron. Letra grande (Font A): 48 columnas en papel, 45 útiles tras el margen
   * izquierdo que pone Electron a las comandas. Artículos y mensaje van a doble alto para que se lean de lejos.
   * @param list<array<string, mixed>> $lineas
   */
  private function textoComanda(string $titulo, string $cocina, int $mesa, int $albaran, string $puesto, array $lineas, string $mensaje): string
  {
    $ancho = 45;
    $out = [];
    // Una anulación se reconoce por el título, que ocupa toda la línea con asteriscos.
    $anulacion = $titulo === 'ANULACION';
    $sep = str_repeat('-', $ancho);
    $out[] = '@@DOBLE@@' . ($anulacion ? $this->rellenarAsteriscos($titulo, $ancho) : $this->centrar($titulo, $ancho));
    $out[] = '@@DOBLE@@' . $this->centrar(mb_strtoupper($cocina), $ancho);
    $out[] = '@@GRANDE@@' . $sep;
    // La mesa es lo primero que busca el camarero: a doble alto.
    $out[] = '@@DOBLE@@Mesa ' . ($mesa > 0 ? $mesa : '-');
    $out[] = '@@GRANDE@@Cuenta ' . $albaran . '   ' . date('d/m/Y H:i');
    $out[] = '@@GRANDE@@Puesto ' . trim($puesto);
    $out[] = '@@GRANDE@@' . $sep;
    // En una anulación cada línea va entre asteriscos para que no se confunda con una comanda normal.
    foreach ($lineas as $l) {
      // Mensaje del ticket («ENTRANTES»): título que separa los productos que van detrás.
      if ($this->esMensajeCuenta($l)) {
        $titulo = mb_substr(mb_strtoupper(trim((string) $l['Descripcion'])), 0, $ancho - 6);
        $out[] = '@@DOBLE@@' . $this->rellenarAsteriscos($titulo, $ancho, '=');
        continue;
      }
      $cant = rtrim(rtrim(number_format((float) $l['Cantidad'], 3, ',', ''), '0'), ',');
      // Con comensal (tienda que lo pide): «C2 2 x Hamburguesa» para saber quién la ha pedido.
      $comensal = $this->comensalDeLinea($l);
      $texto = ($comensal !== null ? 'C' . $comensal . ' ' : '') . $cant . ' x ' . $l['Descripcion'];
      if ($anulacion) {
        foreach ($this->envolver($texto, $ancho - 8) as $t) {
          $out[] = '@@DOBLE@@*** ' . $t . ' ***';
        }
      } else {
        foreach ($this->envolver($texto, $ancho) as $t) {
          $out[] = '@@DOBLE@@' . $t;
        }
      }
      // Notas del producto (varias, separadas por «;»): una por línea, sangradas bajo su producto.
      $notas = preg_split('/\s*;\s*/u', trim((string) ($l['Anotacion'] ?? '')), -1, PREG_SPLIT_NO_EMPTY) ?: [];
      foreach ($notas as $nota) {
        foreach ($this->envolver('>> ' . mb_strtoupper($nota), max(10, $ancho - 3)) as $t) {
          $out[] = '@@GRANDE@@   ' . $t;
        }
      }
      // Línea en blanco entre productos: en cocina se leen mejor separados.
      $out[] = '';
    }
    if ($mensaje !== '') {
      $out[] = '@@GRANDE@@' . $sep;
      foreach ($this->envolver($mensaje, $ancho) as $t) {
        $out[] = '@@DOBLE@@' . $t;
      }
    }
    $out[] = '@@GRANDE@@' . $sep;
    $out[] = '';
    return implode("\n", $out) . "\n";
  }

  /** Título de anulación: texto centrado con asteriscos hasta ocupar toda la línea. */
  private function rellenarAsteriscos(string $t, int $ancho, string $relleno = '*'): string
  {
    $t = ' ' . trim($t) . ' ';
    $falta = max(0, $ancho - mb_strlen($t));
    $izq = intdiv($falta, 2);
    return str_repeat($relleno, $izq) . $t . str_repeat($relleno, $falta - $izq);
  }

  /** Línea de mensaje del ticket (artículo «NO», sin importe ni stock): separa los productos por apartados. */
  private function esMensajeCuenta(array $l): bool
  {
    return strtoupper(trim((string) ($l['Articulo'] ?? ''))) === 'NO';
  }

  /** Clave de un apartado: su texto en mayúsculas («Entrantes» y «ENTRANTES» son el mismo apartado). */
  private function claveApartado(array $l): string
  {
    return mb_strtoupper(trim((string) $l['Descripcion']));
  }

  /** Comensal de una línea (1..N), o null si la línea no lo lleva. */
  private function comensalDeLinea(array $l): ?int
  {
    $c = (int) ($l['Comensal'] ?? 0);
    return $c > 0 ? $c : null;
  }

  private function centrar(string $t, int $ancho): string
  {
    $t = mb_substr($t, 0, $ancho);
    return str_repeat(' ', max(0, intdiv($ancho - mb_strlen($t), 2))) . $t;
  }

  /** @return list<string> */
  private function envolver(string $t, int $ancho): array
  {
    $palabras = preg_split('/\s+/u', trim($t), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $lineas = [];
    $actual = '';
    foreach ($palabras as $p) {
      while (mb_strlen($p) > $ancho) {
        if ($actual !== '') {
          $lineas[] = $actual;
          $actual = '';
        }
        $lineas[] = mb_substr($p, 0, $ancho);
        $p = mb_substr($p, $ancho);
      }
      if ($actual === '') {
        $actual = $p;
      } elseif (mb_strlen($actual . ' ' . $p) <= $ancho) {
        $actual .= ' ' . $p;
      } else {
        $lineas[] = $actual;
        $actual = $p;
      }
    }
    if ($actual !== '') {
      $lineas[] = $actual;
    }
    return $lineas ?: [''];
  }

  /** @param list<int> $codigos @return array<int, string> */
  private function nombresCocinas(array $codigos): array
  {
    $nombres = [];
    $sql = 'SELECT Codigo, IFNULL(Descripcion, \'\') AS Descripcion FROM Cocinas';
    $params = [];
    if ($codigos !== []) {
      $sql .= ' WHERE Codigo IN (' . implode(',', array_map('intval', $codigos)) . ')';
    }
    foreach ($this->filas($sql . ' ORDER BY Codigo', $params) as $r) {
      $nombres[(int) $r['Codigo']] = trim((string) $r['Descripcion']);
    }
    return $nombres;
  }

  /** Comprueba que una cocina existe. 0 significa «sin cocina» y se acepta. */
  private function exigirCocina(int $cocina, string $campo): void
  {
    if ($cocina === 0) {
      return;
    }
    $st = $this->pdo->prepare('SELECT COUNT(*) FROM Cocinas WHERE Codigo = :c');
    $st->execute(['c' => $cocina]);
    if ((int) $st->fetchColumn() === 0) {
      throw new \InvalidArgumentException($campo . ' no existe');
    }
  }

  /** @template T @param callable(): T $fn @return T */
  private function transaccion(callable $fn): mixed
  {
    $this->pdo->beginTransaction();
    try {
      $resultado = $fn();
      $this->pdo->commit();
      return $resultado;
    } catch (\Throwable $e) {
      if ($this->pdo->inTransaction()) {
        $this->pdo->rollBack();
      }
      throw $e;
    }
  }

  private function asegurarActivo(string $empresa): void
  {
    $st = $this->pdo->prepare('SELECT IFNULL(Restaurante, 0) FROM Empresas_Ges WHERE Codigo = :empresa');
    $st->execute(['empresa' => $empresa]);
    $activo = $st->fetchColumn();
    if ($activo === false || (int) $activo !== 1) {
      throw new \RuntimeException('Las funciones de restaurante no están activadas en esta tienda', 409);
    }
  }

  private function empresa(string $empresa): string
  {
    $empresa = trim($empresa);
    if ($empresa === '' || strlen($empresa) > 3) {
      throw new \InvalidArgumentException('Tienda no válida');
    }
    return $empresa;
  }

  private function texto(mixed $valor, int $max, string $campo, bool $opcional = false): string
  {
    $t = trim((string) $valor);
    if ($t === '' && !$opcional) {
      throw new \InvalidArgumentException($campo . ' es obligatorio');
    }
    if (mb_strlen($t) > $max) {
      throw new \InvalidArgumentException($campo . ' supera ' . $max . ' caracteres');
    }
    return $t;
  }

  private function entero(mixed $valor, int $min, int $max, string $campo): int
  {
    if (!is_numeric($valor) || (int) $valor != $valor) {
      throw new \InvalidArgumentException($campo . ' debe ser un número entero');
    }
    $n = (int) $valor;
    if ($n < $min || $n > $max) {
      throw new \InvalidArgumentException($campo . ' debe estar entre ' . $min . ' y ' . $max);
    }
    return $n;
  }

  /** @param array<string, mixed> $params @return list<array<string, mixed>> */
  private function filas(string $sql, array $params): array
  {
    $st = $this->pdo->prepare($sql);
    $st->execute($params);
    return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
  }
}
