<?php

declare(strict_types=1);

namespace Descartes\Api\Services;

use Descartes\Api\Repositories\RolPermisoRepository;
use Descartes\Api\Repositories\RolRepository;
use Descartes\Api\Services\Listados\ListadosPermisosModulo;

final class RolService
{
  /** @var list<string> */
  private const MODULOS_BASE = [
    'mantenimiento',
    'empresas',
    'tiendas',
    'usuarios',
    'roles',
    'trabajadores',
    'puestos',
    'puestos-parametros',
    'puestos-trabajo',
    'articulos',
    'macrofamilias',
    'familias',
    'subfamilias',
    'agrupaciones',
    'secciones',
    'subsecciones',
    'tipos-descuento',
    'clientes',
    'actividades',
    'intereses-comerciales',
    'aseguradoras',
    'centros-administrativos',
    'oferta-clientes',
    'campanas',
    'proveedores',
    'oferta-proveedores',
    'almacenes',
    'impuestos',
    'formas-pago',
    'compras',
    'etiquetas',
    'ventas',
    'ventas-situacion',
    'ventas-arqueo',
    'ventas-arqueo-desglose',
    'ventas-anulaciones',
    'ventas-cobros-pagos',
    'ventas-vales',
    'ventas-pedidos',
    'ventas-abc',
    'compras-abc',
    'facturacion',
    'facturacion-contabilidad',
    'facturacion-manual',
    'facturacion-generacion',
    'facturacion-impresion',
    'facturacion-diario',
    'facturacion-albaranes-pendientes',
    'facturacion-retroceso',
    'facturacion-sii',
    'albaranes-periodicos',
    'inventario',
    'listados',
    'listados-informe-tickets',
    'listados-extracto-clientes',
    'listados-clientes',
    'listados-stock',
    'listados-stock-minimos',
    'listados-informe-iva',
    'listados-detalle-ventas',
    'listados-comisiones-proveedor',
    'listados-comisiones-trabajadores',
    'listados-comisiones-albaranes',
    'listados-pendientes-entrega',
    'tpv',
    'restaurante',
  ];

  /**
   * Si un modulo hijo no tiene fila guardada, hereda del padre (roles antiguos).
   *
   * @var array<string, string>
   */
  private const MODULO_PADRE_BASE = [
    'macrofamilias' => 'articulos',
    'familias' => 'articulos',
    'subfamilias' => 'articulos',
    'agrupaciones' => 'articulos',
    'secciones' => 'articulos',
    'subsecciones' => 'articulos',
    'tipos-descuento' => 'articulos',
    'actividades' => 'clientes',
    'intereses-comerciales' => 'clientes',
    'aseguradoras' => 'clientes',
    'centros-administrativos' => 'clientes',
    'oferta-clientes' => 'clientes',
    'campanas' => 'clientes',
    'oferta-proveedores' => 'proveedores',
    'puestos-parametros' => 'puestos',
    'puestos-trabajo' => 'puestos',
    'ventas-situacion' => 'ventas',
    'ventas-arqueo' => 'ventas',
    'ventas-arqueo-desglose' => 'ventas',
    'ventas-anulaciones' => 'ventas',
    'ventas-cobros-pagos' => 'ventas',
    'ventas-vales' => 'ventas',
    'ventas-pedidos' => 'ventas',
    'ventas-abc' => 'ventas',
    'compras-abc' => 'compras',
    'facturacion-manual' => 'facturacion',
    'facturacion-contabilidad' => 'facturacion',
    'facturacion-generacion' => 'facturacion',
    'facturacion-impresion' => 'facturacion',
    'facturacion-diario' => 'facturacion',
    'facturacion-albaranes-pendientes' => 'facturacion',
    'facturacion-retroceso' => 'facturacion',
    'facturacion-sii' => 'facturacion',
    'albaranes-periodicos' => 'facturacion-manual',
    'listados-informe-tickets' => 'listados',
    'listados-extracto-clientes' => 'listados',
    'listados-clientes' => 'listados',
    'listados-stock' => 'listados',
    'listados-stock-minimos' => 'listados',
    'listados-informe-iva' => 'listados',
    'listados-detalle-ventas' => 'listados',
    'listados-comisiones-proveedor' => 'listados',
    'listados-comisiones-trabajadores' => 'listados',
    'listados-comisiones-albaranes' => 'listados',
    'listados-pendientes-entrega' => 'listados',
  ];

  /** @return list<string> */
  public static function modulos(): array
  {
    return array_merge(self::MODULOS_BASE, ListadosPermisosModulo::todosSubmodulos());
  }

  /** @return array<string, string> */
  public static function moduloPadre(): array
  {
    return array_merge(self::MODULO_PADRE_BASE, ListadosPermisosModulo::moduloPadreSubmodulos());
  }

  private RolRepository $rolRepository;
  private RolPermisoRepository $rolPermisoRepository;
  private DependencyCheckService $dependencyCheckService;

  public function __construct(
    RolRepository $rolRepository,
    RolPermisoRepository $rolPermisoRepository,
    DependencyCheckService $dependencyCheckService
  ) {
    $this->rolRepository = $rolRepository;
    $this->rolPermisoRepository = $rolPermisoRepository;
    $this->dependencyCheckService = $dependencyCheckService;
  }

  public function obtenerPermisos(string $rolCodigo): array
  {
    $this->assertRolExists($rolCodigo);

    $stored = $this->rolPermisoRepository->findByRol($rolCodigo);
    $byModulo = [];
    foreach ($stored as $row) {
      $byModulo[$row['modulo']] = $row;
    }

    $result = [];
    foreach (self::modulos() as $modulo) {
      $result[] = $byModulo[$modulo] ?? $this->permisoPorDefecto($modulo, $byModulo);
    }

    return $result;
  }

  public function actualizarPermisos(string $rolCodigo, array $permisos): array
  {
    $this->assertRolExists($rolCodigo);
    $this->validarPermisos($permisos);
    $this->rolPermisoRepository->replaceForRol($rolCodigo, $permisos);

    return $this->obtenerPermisos($rolCodigo);
  }

  public function assertPuedeEliminarRol(string $rolCodigo): void
  {
    $check = $this->dependencyCheckService->puedeDarDeBaja('roles', $rolCodigo);
    if (!$check['ok']) {
      throw new DependencyException(
        'No se puede dar de baja el rol porque tiene usuarios activos asignados',
        $check['dependencias']
      );
    }
  }

  private function assertRolExists(string $rolCodigo): void
  {
    if (!$this->rolRepository->exists($rolCodigo)) {
      throw new \RuntimeException('Rol no encontrado');
    }
  }

  /**
   * @param array<string, array<string, mixed>> $byModulo
   * @return array{modulo: string, ver: bool, crear: bool, editar: bool, eliminar: bool}
   */
  private function permisoPorDefecto(string $modulo, array $byModulo): array
  {
    $padre = self::moduloPadre()[$modulo] ?? null;
    if ($padre !== null && isset($byModulo[$padre])) {
      $base = $byModulo[$padre];
      return [
        'modulo' => $modulo,
        'ver' => (bool) $base['ver'],
        'crear' => (bool) $base['crear'],
        'editar' => (bool) $base['editar'],
        'eliminar' => (bool) $base['eliminar'],
      ];
    }

    return [
      'modulo' => $modulo,
      'ver' => false,
      'crear' => false,
      'editar' => false,
      'eliminar' => false,
    ];
  }

  private function validarPermisos(array $permisos): void
  {
    if ($permisos === []) {
      throw new \InvalidArgumentException('La matriz de permisos no puede estar vacia');
    }

    foreach ($permisos as $permiso) {
      if (!isset($permiso['modulo']) || !in_array($permiso['modulo'], self::modulos(), true)) {
        throw new \InvalidArgumentException('Modulo de permiso no valido');
      }
    }
  }
}
