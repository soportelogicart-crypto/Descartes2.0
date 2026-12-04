<?php

declare(strict_types=1);

/**
 * Asigna las fotos de las botellas de Loxarel a sus artículos y a las teclas del TPV.
 *
 * Los ficheros están en descartes-gestion/public/productos/<CODIGO>.jpg (foto de menor resolución del
 * material de la bodega). Como en legacy (DefPlus.H_ICON), en la base se guarda la ruta completa del
 * fichero en disco, que es la que lee Electron (varchar(100)).
 *
 * Escribe Articulos.Imagen y DefPlus.H_ICON (teclas cuyo H_VALOR1 es el artículo). Solo rellena lo
 * que está vacío: no pisa una imagen que el usuario ya haya puesto, salvo con --forzar.
 *
 * Uso: php scripts/asignar-imagenes-productos-loxarel.php [base] [--forzar] [--simular]
 *   base por defecto: loxarel. Variables: SMOKE_MYSQL_HOST, SMOKE_MYSQL_USER, SMOKE_MYSQL_PASS.
 */

$argumentos = array_slice($argv, 1);
$forzar = in_array('--forzar', $argumentos, true);
$simular = in_array('--simular', $argumentos, true);
$base = 'loxarel';
foreach ($argumentos as $a) {
  if (!str_starts_with($a, '--')) {
    $base = $a;
  }
}
if (!preg_match('/^[A-Za-z0-9_]+$/', $base)) {
  fwrite(STDERR, "Nombre de base no válido\n");
  exit(1);
}

/** Código de artículo => fichero de imagen (en public/productos). */
$imagenes = [
  'LX003' => 'LX003.jpg', // Xarel.lo de Loxarel Àmfores
  'LX004' => 'LX004.jpg', // LXV Xarel.lo Vermell
  'LX006' => 'LX006.jpg', // Gaia de Loxarel
  'LX009' => 'LX009.jpg', // Himen 2022
  'LX010' => 'LX010.jpg', // Petit Arnau
  'LX012' => 'LX012.jpg', // Ops Garnatxa Negra
  'LX015' => 'LX015.jpg', // 790 Pecats
  'LX017' => 'LX017.jpg', // 999 Rosat BN
  'LX018' => 'LX018.jpg', // Vintage BN
  'LX022' => 'LX022.jpg', // MM 2018 BN
  'LX024' => 'LX024.jpg', // 109 2015 BN
  'LX025' => 'LX025.jpg', // Himen Criança Biològica
  'LX026' => 'LX026.jpg', // A Pèl Xarel.lo Àmfora (ancestral)
];

/** Carpeta de las fotos en este PC; la ruta completa es lo que se guarda en la base. */
$carpeta = realpath(dirname(__DIR__, 2) . '/descartes-gestion/public/productos');
if ($carpeta === false) {
  fwrite(STDERR, "No existe la carpeta de imágenes (descartes-gestion/public/productos)\n");
  exit(1);
}
$carpeta = str_replace('/', '\\', $carpeta);

$pdo = new PDO(
  'mysql:host=' . (getenv('SMOKE_MYSQL_HOST') ?: '127.0.0.1') . ';port=3306;dbname=' . $base . ';charset=utf8mb4',
  getenv('SMOKE_MYSQL_USER') ?: 'root',
  getenv('SMOKE_MYSQL_PASS') ?: '',
  [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
);

$condicion = $forzar ? '1 = 1' : "(%s IS NULL OR TRIM(%s) = '')";
$artSql = 'UPDATE Articulos SET Imagen = :img WHERE TRIM(Codigo) = :cod AND ' . sprintf($condicion, 'Imagen', 'Imagen');
$teclaSql = 'UPDATE DefPlus SET H_ICON = :img WHERE TRIM(H_VALOR1) = :cod AND ' . sprintf($condicion, 'H_ICON', 'H_ICON');
$existe = $pdo->prepare('SELECT COUNT(*) FROM Articulos WHERE TRIM(Codigo) = :cod');

$art = $pdo->prepare($artSql);
$tecla = $pdo->prepare($teclaSql);
$totalArt = 0;
$totalTeclas = 0;
foreach ($imagenes as $codigo => $fichero) {
  $ruta = $carpeta . '\\' . $fichero;
  if (!is_file($ruta)) {
    echo "  --  $codigo: no existe $ruta (se omite)\n";
    continue;
  }
  if (strlen($ruta) > 100) {
    echo "  --  $codigo: la ruta supera 100 caracteres (se omite)\n";
    continue;
  }
  $existe->execute(['cod' => $codigo]);
  if ((int) $existe->fetchColumn() === 0) {
    echo "  --  $codigo no existe en $base (se omite)\n";
    continue;
  }
  if ($simular) {
    echo "  sim  $codigo <- $ruta\n";
    continue;
  }
  $art->execute(['img' => $ruta, 'cod' => $codigo]);
  $tecla->execute(['img' => $ruta, 'cod' => $codigo]);
  $totalArt += $art->rowCount();
  $totalTeclas += $tecla->rowCount();
  echo sprintf("  ok   %s <- %s (artículo: %d, teclas: %d)\n", $codigo, $ruta, $art->rowCount(), $tecla->rowCount());
}
echo $simular ? "Simulación: no se ha escrito nada.\n" : "Artículos actualizados: $totalArt. Teclas actualizadas: $totalTeclas.\n";
