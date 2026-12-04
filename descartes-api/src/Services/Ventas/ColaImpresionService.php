<?php

declare(strict_types=1);

namespace Descartes\Api\Services\Ventas;

use PDO;

/**
 * Cola de impresión de tickets por puesto.
 *
 * Los clientes sin impresoras (móvil, navegador, nube) dejan aquí el ticket y el Electron del puesto
 * al que están asignados lo recoge e imprime en las impresoras de ese puesto. No hace falta que la
 * API alcance al equipo del puesto, así que funciona igual en red local que en la nube.
 *
 * Estados: pendiente → enviado (un Electron lo ha recogido) → impreso | error. Un trabajo que nadie
 * recoge caduca y no sale horas después. Funciona en MySQL y SQL Server (las fechas las pone PHP).
 */
final class ColaImpresionService
{
  /** Un trabajo que ningún Electron recoge en este tiempo caduca. */
  public const CADUCIDAD_SEGUNDOS = 600;
  /** Un trabajo recogido que no se confirma en este tiempo vuelve a estar disponible. */
  public const RECLAMO_SEGUNDOS = 60;
  /** Intentos de impresión antes de darlo por fallido. */
  public const MAX_INTENTOS = 3;
  private const MAX_TEXTO = 20000;

  private static bool $comprobado = false;

  private PDO $pdo;

  public function __construct(PDO $pdo)
  {
    $this->pdo = $pdo;
  }

  /**
   * Deja un ticket en la cola del puesto.
   *
   * @param array<string, mixed> $datos texto, impresora, tipo, abrirCajon, cortar, ancho
   * @return array{id: int, puesto: string, impresora: string, estado: string}
   */
  public function encolar(string $puesto, array $datos): array
  {
    $this->asegurar();
    $origen = $this->puesto($puesto);
    // Un puesto sin impresoras (móvil) imprime por el puesto físico indicado en su ficha.
    $puesto = $this->puestoDeImpresion($origen);
    $redirigido = $puesto !== $origen;

    $texto = str_replace(["\r\n", "\r"], "\n", (string) ($datos['texto'] ?? ''));
    // La marca @@EMBLEMA@@ se conserva: el logo está en el PC del puesto (Electron), que lo añade al imprimir.
    $texto = trim($texto);
    if ($texto === '') {
      throw new \InvalidArgumentException('texto es obligatorio');
    }
    if (mb_strlen($texto) > self::MAX_TEXTO) {
      throw new \InvalidArgumentException('El ticket es demasiado largo');
    }

    // La impresora indicada por el cliente es del puesto de origen: si se redirige, manda la del puesto físico.
    $impresora = $redirigido ? '' : trim((string) ($datos['impresora'] ?? ''));
    if ($impresora === '') {
      $impresora = $this->impresoraTicketsPuesto($puesto);
    }
    if ($impresora === '') {
      throw new \InvalidArgumentException(
        'El puesto ' . $puesto . ' no tiene impresora de tickets configurada (Puestos → Tickets).'
      );
    }

    $tipo = preg_replace('/[^a-z0-9_-]/i', '', (string) ($datos['tipo'] ?? 'ticket')) ?: 'ticket';
    $st = $this->pdo->prepare(
      'INSERT INTO ColaImpresion (Puesto, Impresora, Tipo, Texto, AbrirCajon, Cortar, Ancho, Estado, Intentos, Creado)
       VALUES (:puesto, :impresora, :tipo, :texto, :cajon, :cortar, :ancho, :estado, 0, :creado)'
    );
    $st->execute([
      'puesto' => $puesto,
      'impresora' => mb_substr($impresora, 0, 100),
      'tipo' => mb_substr($tipo, 0, 20),
      'texto' => $texto,
      'cajon' => !empty($datos['abrirCajon']) ? 1 : 0,
      'cortar' => !array_key_exists('cortar', $datos) || !empty($datos['cortar']) ? 1 : 0,
      'ancho' => max(24, min(64, (int) ($datos['ancho'] ?? 64))),
      'estado' => 'pendiente',
      'creado' => $this->ahora(),
    ]);

    return [
      'id' => (int) $this->pdo->lastInsertId(),
      'puesto' => $puesto,
      'impresora' => $impresora,
      'estado' => 'pendiente',
    ];
  }

  /**
   * Trabajos que el Electron de un puesto debe imprimir. Al devolverlos los reserva, para que dos
   * equipos con el mismo puesto no impriman lo mismo dos veces.
   *
   * @return list<array<string, mixed>>
   */
  public function pendientes(string $puesto): array
  {
    $this->asegurar();
    $puesto = $this->puesto($puesto);
    $ahora = $this->ahora();

    $this->pdo->prepare(
      "UPDATE ColaImpresion SET Estado = 'caducado', Error = :error
       WHERE Puesto = :puesto AND Estado IN ('pendiente', 'enviado') AND Creado < :limite"
    )->execute([
      'error' => 'Nadie recogió el ticket a tiempo',
      'puesto' => $puesto,
      'limite' => $this->antes(self::CADUCIDAD_SEGUNDOS),
    ]);

    $hace = $this->antes(self::RECLAMO_SEGUNDOS);
    $st = $this->pdo->prepare(
      "SELECT Id, Tipo, Impresora, Texto, AbrirCajon, Cortar, Ancho FROM ColaImpresion
       WHERE Puesto = :puesto
         AND (Estado = 'pendiente' OR (Estado = 'enviado' AND Reclamado < :hace))
       ORDER BY Id"
    );
    $st->execute(['puesto' => $puesto, 'hace' => $hace]);

    $reservar = $this->pdo->prepare(
      "UPDATE ColaImpresion SET Estado = 'enviado', Reclamado = :ahora
       WHERE Id = :id AND (Estado = 'pendiente' OR (Estado = 'enviado' AND Reclamado < :hace))"
    );
    $out = [];
    foreach (array_slice($st->fetchAll(PDO::FETCH_ASSOC), 0, 20) as $r) {
      $reservar->execute(['ahora' => $ahora, 'id' => (int) $r['Id'], 'hace' => $hace]);
      if ($reservar->rowCount() !== 1) {
        continue; // otro equipo se lo ha llevado antes
      }
      $out[] = [
        'id' => (int) $r['Id'],
        'tipo' => (string) $r['Tipo'],
        'impresora' => trim((string) $r['Impresora']),
        'texto' => (string) $r['Texto'],
        'abrirCajon' => (int) $r['AbrirCajon'] === 1,
        'cortar' => (int) $r['Cortar'] === 1,
        'ancho' => (int) $r['Ancho'],
      ];
    }
    return $out;
  }

  /**
   * Resultado de imprimir un trabajo. Si falla se reintenta; tras varios fallos queda en error.
   *
   * @return array{id: int, estado: string}
   */
  public function resultado(string $puesto, int $id, bool $ok, string $error): array
  {
    $this->asegurar();
    $puesto = $this->puesto($puesto);
    $st = $this->pdo->prepare('SELECT Intentos FROM ColaImpresion WHERE Id = :id AND Puesto = :puesto');
    $st->execute(['id' => $id, 'puesto' => $puesto]);
    $intentos = $st->fetchColumn();
    if ($intentos === false) {
      throw new \RuntimeException('Trabajo de impresión no encontrado', 404);
    }

    if ($ok) {
      $this->pdo->prepare(
        "UPDATE ColaImpresion SET Estado = 'impreso', Intentos = Intentos + 1, Error = NULL, Impreso = :ahora WHERE Id = :id"
      )->execute(['ahora' => $this->ahora(), 'id' => $id]);
      return ['id' => $id, 'estado' => 'impreso'];
    }

    $n = (int) $intentos + 1;
    $estado = $n >= self::MAX_INTENTOS ? 'error' : 'pendiente';
    $this->pdo->prepare(
      'UPDATE ColaImpresion SET Estado = :estado, Intentos = :n, Error = :error, Reclamado = NULL WHERE Id = :id'
    )->execute([
      'estado' => $estado,
      'n' => $n,
      'error' => mb_substr($error !== '' ? $error : 'Error de impresión', 0, 255),
      'id' => $id,
    ]);
    return ['id' => $id, 'estado' => $estado];
  }

  /**
   * Estado de un trabajo, para que quien lo encoló sepa si salió.
   *
   * @return array{id: int, estado: string, error: string, impresora: string}
   */
  public function estado(string $puesto, int $id): array
  {
    $this->asegurar();
    $puesto = $this->puesto($puesto);
    $st = $this->pdo->prepare('SELECT Estado, Error, Impresora FROM ColaImpresion WHERE Id = :id AND Puesto = :puesto');
    $st->execute(['id' => $id, 'puesto' => $puesto]);
    $r = $st->fetch(PDO::FETCH_ASSOC);
    if ($r === false) {
      throw new \RuntimeException('Trabajo de impresión no encontrado', 404);
    }
    return [
      'id' => $id,
      'estado' => (string) $r['Estado'],
      'error' => trim((string) ($r['Error'] ?? '')),
      'impresora' => trim((string) $r['Impresora']),
    ];
  }

  private function puesto(string $puesto): string
  {
    $puesto = trim($puesto);
    if ($puesto === '' || mb_strlen($puesto) > 10) {
      throw new \InvalidArgumentException('puesto no válido');
    }
    return $puesto;
  }

  private function ahora(): string
  {
    return date('Y-m-d H:i:s');
  }

  private function antes(int $segundos): string
  {
    return date('Y-m-d H:i:s', time() - $segundos);
  }

  private function impresoraTicketsPuesto(string $puesto): string
  {
    try {
      $st = $this->pdo->prepare('SELECT ImpresoraTickets, ImpresoraTicketsF FROM Puestos WHERE RTRIM(Puesto) = :p');
      $st->execute(['p' => $puesto]);
      $fila = $st->fetch(PDO::FETCH_ASSOC);
      if (!$fila) {
        return '';
      }
      $principal = trim((string) ($fila['ImpresoraTickets'] ?? ''));
      return $principal !== '' ? $principal : trim((string) ($fila['ImpresoraTicketsF'] ?? ''));
    } catch (\Throwable $e) {
      return '';
    }
  }

  /**
   * Puesto cuyo Electron imprime lo de $origen: el indicado en Puestos.PuestoImpresion o el propio.
   * Solo se salta un nivel (no hay cadenas de redirecciones).
   */
  private function puestoDeImpresion(string $origen): string
  {
    try {
      $st = $this->pdo->prepare('SELECT PuestoImpresion FROM Puestos WHERE RTRIM(Puesto) = :p');
      $st->execute(['p' => $origen]);
      $destino = trim((string) ($st->fetchColumn() ?: ''));
    } catch (\Throwable $e) {
      // Columna aún no creada: se imprime en el propio puesto.
      return $origen;
    }
    if ($destino === '' || $destino === $origen) {
      return $origen;
    }
    $st = $this->pdo->prepare('SELECT COUNT(*) FROM Puestos WHERE RTRIM(Puesto) = :p');
    $st->execute(['p' => $destino]);
    if ((int) $st->fetchColumn() === 0) {
      throw new \InvalidArgumentException(
        'El puesto de impresión «' . $destino . '» del puesto ' . $origen . ' no existe (Puestos → Imprimir en el puesto).'
      );
    }
    return $destino;
  }

  /** Crea la tabla si falta (MySQL y SQL Server). Con SQL Server también existe la migración 033. */
  private function asegurar(): void
  {
    if (self::$comprobado) {
      return;
    }
    try {
      if ($this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
        $this->pdo->exec(
          'CREATE TABLE IF NOT EXISTS `ColaImpresion` (
            `Id` int NOT NULL AUTO_INCREMENT,
            `Puesto` varchar(10) NOT NULL,
            `Impresora` varchar(100) NOT NULL DEFAULT \'\',
            `Tipo` varchar(20) NOT NULL DEFAULT \'ticket\',
            `Texto` mediumtext NOT NULL,
            `AbrirCajon` tinyint(1) NOT NULL DEFAULT 0,
            `Cortar` tinyint(1) NOT NULL DEFAULT 1,
            `Ancho` smallint NOT NULL DEFAULT 56,
            `Estado` varchar(10) NOT NULL DEFAULT \'pendiente\',
            `Intentos` tinyint NOT NULL DEFAULT 0,
            `Error` varchar(255) NULL,
            `Creado` datetime NOT NULL,
            `Reclamado` datetime NULL,
            `Impreso` datetime NULL,
            PRIMARY KEY (`Id`),
            KEY `IX_ColaImpresion_Puesto` (`Puesto`, `Estado`)
          ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
        );
      } else {
        $this->pdo->exec(
          "IF OBJECT_ID('dbo.ColaImpresion', 'U') IS NULL
           BEGIN
             CREATE TABLE [dbo].[ColaImpresion] (
               [Id] int IDENTITY(1,1) NOT NULL PRIMARY KEY,
               [Puesto] varchar(10) NOT NULL,
               [Impresora] nvarchar(100) NOT NULL DEFAULT '',
               [Tipo] varchar(20) NOT NULL DEFAULT 'ticket',
               [Texto] nvarchar(max) NOT NULL,
               [AbrirCajon] bit NOT NULL DEFAULT 0,
               [Cortar] bit NOT NULL DEFAULT 1,
               [Ancho] smallint NOT NULL DEFAULT 56,
               [Estado] varchar(10) NOT NULL DEFAULT 'pendiente',
               [Intentos] tinyint NOT NULL DEFAULT 0,
               [Error] nvarchar(255) NULL,
               [Creado] datetime NOT NULL,
               [Reclamado] datetime NULL,
               [Impreso] datetime NULL
             );
             CREATE INDEX [IX_ColaImpresion_Puesto] ON [dbo].[ColaImpresion] ([Puesto], [Estado]);
           END"
        );
      }
    } catch (\Throwable $e) {
      // Sin permisos para crear tablas: la consulta posterior avisará y la migración 033 la crea.
    }
    self::$comprobado = true;
  }
}
