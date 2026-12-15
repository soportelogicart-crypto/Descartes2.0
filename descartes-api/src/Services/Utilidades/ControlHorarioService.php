<?php

declare(strict_types=1);

namespace Descartes\Api\Services\Utilidades;

use PDO;
use RuntimeException;

/**
 * F1: Control Horario / Registro de jornada sobre la tabla [ControlHorario].
 */
final class ControlHorarioService
{
  private PDO $pdo;

  public function __construct(PDO $pdo)
  {
    $this->pdo = $pdo;
  }

  /**
   * Estado actual de fichaje del vendedor (si tiene jornada abierta sin FechaSalida).
   *
   * @return array<string, mixed>
   */
  public function estado(string $vendedor): array
  {
    $v = trim($vendedor);
    if ($v === '') {
      return ['vendedor' => '', 'enJornada' => false, 'abierta' => null];
    }

    $stmt = $this->pdo->prepare(
      'SELECT TOP 1 Vendedor, FechaEntrada, Observaciones
       FROM ControlHorario
       WHERE Vendedor = :vendedor AND FechaSalida IS NULL
       ORDER BY FechaEntrada DESC'
    );
    $stmt->execute(['vendedor' => $v]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$row) {
      return ['vendedor' => $v, 'enJornada' => false, 'abierta' => null];
    }

    return [
      'vendedor' => $v,
      'enJornada' => true,
      'abierta' => [
        'fechaEntrada' => (string) ($row['FechaEntrada'] ?? ''),
        'observaciones' => trim((string) ($row['Observaciones'] ?? '')),
      ],
    ];
  }

  /**
   * Registra fichaje de entrada para el vendedor.
   *
   * @return array<string, mixed>
   */
  public function ficharEntrada(string $vendedor, string $observaciones = ''): array
  {
    $v = mb_substr(trim($vendedor), 0, 4);
    if ($v === '') {
      throw new RuntimeException('Debe indicar el código de empleado', 400);
    }

    $est = $this->estado($v);
    if ($est['enJornada']) {
      throw new RuntimeException('El empleado ya tiene una jornada abierta. Fiche la salida primero.', 409);
    }

    $ahora = date('Y-m-d H:i:s');
    $obs = mb_substr(trim($observaciones), 0, 50);

    $stmt = $this->pdo->prepare(
      'INSERT INTO ControlHorario (Vendedor, FechaEntrada, FechaSalida, Observaciones, ObservacionesSalida)
       VALUES (:vendedor, CONVERT(datetime, :fechaEntrada, 120), NULL, :obs, NULL)'
    );
    $stmt->execute([
      'vendedor' => $v,
      'fechaEntrada' => $ahora,
      'obs' => $obs !== '' ? $obs : null,
    ]);

    return [
      'ok' => true,
      'vendedor' => $v,
      'fechaEntrada' => $ahora,
      'observaciones' => $obs,
    ];
  }

  /**
   * Cierra la jornada abierta del vendedor registrando FechaSalida.
   *
   * @return array<string, mixed>
   */
  public function ficharSalida(string $vendedor, string $observacionesSalida = ''): array
  {
    $v = mb_substr(trim($vendedor), 0, 4);
    if ($v === '') {
      throw new RuntimeException('Debe indicar el código de empleado', 400);
    }

    $est = $this->estado($v);
    if (!$est['enJornada'] || empty($est['abierta']['fechaEntrada'])) {
      throw new RuntimeException('El empleado no tiene ninguna jornada abierta.', 409);
    }

    $ahora = date('Y-m-d H:i:s');
    $obs = mb_substr(trim($observacionesSalida), 0, 50);
    $entrada = (string) $est['abierta']['fechaEntrada'];

    $stmt = $this->pdo->prepare(
      'UPDATE ControlHorario
       SET FechaSalida = CONVERT(datetime, :fechaSalida, 120),
           ObservacionesSalida = :obs
       WHERE Vendedor = :vendedor AND FechaSalida IS NULL'
    );
    $stmt->execute([
      'fechaSalida' => $ahora,
      'obs' => $obs !== '' ? $obs : null,
      'vendedor' => $v,
    ]);

    return [
      'ok' => true,
      'vendedor' => $v,
      'fechaEntrada' => $entrada,
      'fechaSalida' => $ahora,
      'observacionesSalida' => $obs,
    ];
  }

  /**
   * Listado de jornadas con cálculo de horas trabajadas.
   *
   * @param array<string, mixed> $query
   * @return array<string, mixed>
   */
  public function listado(array $query): array
  {
    $desde = $this->fechaValida($query['desde'] ?? null) ?? (new \DateTimeImmutable('first day of this month'))->format('Y-m-d');
    $hasta = $this->fechaValida($query['hasta'] ?? null) ?? (new \DateTimeImmutable('today'))->format('Y-m-d');
    $vendedor = trim((string) ($query['vendedor'] ?? ''));

    $params = [
      'desde' => $desde . ' 00:00:00',
      'hasta' => $hasta . ' 23:59:59',
    ];
    $where = [
      'ch.FechaEntrada >= CONVERT(datetime, :desde, 120)',
      'ch.FechaEntrada <= CONVERT(datetime, :hasta, 120)',
    ];
    if ($vendedor !== '') {
      $where[] = 'ch.Vendedor = :vendedor';
      $params['vendedor'] = $vendedor;
    }

    $sql = "SELECT TOP 1500
              RTRIM(ch.Vendedor) AS vendedor,
              RTRIM(ISNULL(v.Nombre, '')) AS nombre,
              ch.FechaEntrada AS fechaEntrada,
              ch.FechaSalida AS fechaSalida,
              RTRIM(ISNULL(ch.Observaciones, '')) AS observaciones,
              RTRIM(ISNULL(ch.ObservacionesSalida, '')) AS observacionesSalida
            FROM ControlHorario ch
            LEFT JOIN Vendedores v ON v.Codigo = ch.Vendedor
            WHERE " . implode(' AND ', $where) . "
            ORDER BY ch.FechaEntrada DESC";

    $stmt = $this->pdo->prepare($sql);
    $stmt->execute($params);

    $items = [];
    $totalMinutos = 0;
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
      $ent = (string) ($row['fechaEntrada'] ?? '');
      $sal = !empty($row['fechaSalida']) ? (string) $row['fechaSalida'] : null;
      $minutos = null;
      if ($ent !== '' && $sal !== null) {
        $t1 = strtotime($ent);
        $t2 = strtotime($sal);
        if ($t1 !== false && $t2 !== false && $t2 >= $t1) {
          $minutos = (int) round(($t2 - $t1) / 60);
          $totalMinutos += $minutos;
        }
      }

      $items[] = [
        'vendedor' => (string) ($row['vendedor'] ?? ''),
        'nombre' => (string) ($row['nombre'] ?? ''),
        'fechaEntrada' => substr($ent, 0, 19),
        'fechaSalida' => $sal !== null ? substr($sal, 0, 19) : null,
        'minutos' => $minutos,
        'horasTexto' => $minutos !== null ? sprintf('%dh %02dm', intdiv($minutos, 60), $minutos % 60) : 'En curso',
        'observaciones' => (string) ($row['observaciones'] ?? ''),
        'observacionesSalida' => (string) ($row['observacionesSalida'] ?? ''),
      ];
    }

    return [
      'desde' => $desde,
      'hasta' => $hasta,
      'totalMinutos' => $totalMinutos,
      'totalHorasTexto' => sprintf('%dh %02dm', intdiv($totalMinutos, 60), $totalMinutos % 60),
      'items' => $items,
    ];
  }

  private function fechaValida(mixed $raw): ?string
  {
    $s = trim((string) ($raw ?? ''));
    return preg_match('/^\d{4}-\d{2}-\d{2}$/', $s) ? $s : null;
  }
}
