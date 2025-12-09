<?php
require_once __DIR__ . "/../db_config.php";

// ==== NAV ITEMS =============================================================
$navItems = [
  ['key'=>'estado',      'label'=>'Estado',           'href'=>'/estado.html',         'icon'=>'monitoring'],
  ['key'=>'reportes',    'label'=>'Reportes',         'href'=>'/apimonitor/backend/mostrar_colmenas.php', 'icon'=>'assessment'],
  ['key'=>'lotes',       'label'=>'Registro de lote', 'href'=>'/lotes.html',          'icon'=>'inventory_2'],
  ['key'=>'umbrales',    'label'=>'Umbrales',         'href'=>'/umbrales.html',       'icon'=>'tune'],
  ['key'=>'calefaccion', 'label'=>'Calefacción',      'href'=>'/calefaccion.html',    'icon'=>'thermostat'],
  ['key'=>'recomend',    'label'=>'Recomendaciones',  'href'=>'/recomendaciones.html','icon'=>'recommend'],
  ['key'=>'comentarios', 'label'=>'Comentarios',      'href'=>'/comentarios.html',    'icon'=>'chat'],
];
$activeKey = 'reportes';

// ==== HTML HEAD =============================================================
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <title>Lecturas Recientes de Colmenas</title>
  <script src="https://cdn.tailwindcss.com"></script>
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined" />
</head>
<body class="bg-gray-100">

<div class="flex">
  <!-- NAV -->
  <nav class="w-64 h-screen bg-white shadow-md p-4 space-y-2">
    <h2 class="text-xl font-bold mb-4">Panel Apimonitor</h2>
    <?php foreach ($navItems as $it): 
      $isActive = $it['key'] === $activeKey;
      $aCls = $isActive
        ? 'bg-blue-200 text-gray-900 font-semibold'
        : 'hover:bg-gray-100 text-gray-700 font-medium';
    ?>
      <a class="flex items-center gap-3 px-4 py-2 rounded-md <?= $aCls ?>" href="<?= htmlspecialchars($it['href']) ?>">
        <span class="material-symbols-outlined"><?= htmlspecialchars($it['icon']) ?></span>
        <span><?= htmlspecialchars($it['label']) ?></span>
      </a>
    <?php endforeach; ?>
  </nav>

  <!-- MAIN CONTENT -->
  <main class="flex-1 p-8">
    <h1 class="text-2xl font-bold mb-6">Lecturas Recientes</h1>
    <div class="bg-white p-6 rounded-lg shadow overflow-x-auto">
      <table class="table-auto w-full border-collapse border border-gray-300 text-sm">
        <thead>
          <tr class="bg-gray-200">
            <th class="border px-3 py-2">ID</th>
            <th class="border px-3 py-2">Colmena</th>
            <th class="border px-3 py-2">Temp. Externa (°C)</th>
            <th class="border px-3 py-2">Humedad Externa (%)</th>
            <th class="border px-3 py-2">Temp. Interna (°C)</th>
            <th class="border px-3 py-2">Fecha</th>
            <th class="border px-3 py-2">Hora</th>
          </tr>
        </thead>
        <tbody>
          <?php
          // Ajusta "lecturas" al nombre real de tu tabla
          $res = $mysqli->query("SELECT * FROM lecturas ORDER BY fecha DESC, hora DESC LIMIT 50");
          while ($r = $res->fetch_assoc()):
          ?>
          <tr>
            <td class="border px-3 py-2"><?= htmlspecialchars($r['id']) ?></td>
            <td class="border px-3 py-2"><?= htmlspecialchars($r['colmena_id'] ?? '-') ?></td>
            <td class="border px-3 py-2"><?= htmlspecialchars($r['temperatura_externa']) ?></td>
            <td class="border px-3 py-2"><?= htmlspecialchars($r['humedad_externa']) ?></td>
            <td class="border px-3 py-2"><?= htmlspecialchars($r['temperatura_interna']) ?></td>
            <td class="border px-3 py-2"><?= htmlspecialchars($r['fecha']) ?></td>
            <td class="border px-3 py-2"><?= htmlspecialchars($r['hora']) ?></td>
          </tr>
          <?php endwhile; ?>
        </tbody>
      </table>
    </div>
  </main>
</div>
</body>
</html>
