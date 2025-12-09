<?php
require_once __DIR__ . "/../db_config.php";

/* --------- Parámetros de filtro --------- */
$colmena_id = intval($_GET['colmena_id'] ?? 0);
$start_date = $_GET['start_date'] ?? date('Y-m-d', strtotime('-7 days'));
$end_date   = $_GET['end_date']   ?? date('Y-m-d');
$limit      = max(50, intval($_GET['limit'] ?? 500)); // tope por seguridad

/* --------- Cargar colmenas para el <select> --------- */
$colmenas = [];
$resC = $mysqli->query("SELECT id, codigo, nombre FROM colmenas ORDER BY created_at DESC");
while ($c = $resC->fetch_assoc()) $colmenas[] = $c;

/* --------- Construir query lecturas + JOIN --------- */
$where = " WHERE DATE(l.fecha) BETWEEN ? AND ? ";
$types = "ss";
$params = [$start_date, $end_date];

if ($colmena_id > 0) {
  $where .= " AND l.colmena_id = ? ";
  $types .= "i";
  $params[] = $colmena_id;
}

$sql = "
  SELECT
    l.id, l.colmena_id, l.temperatura_externa, l.humedad_externa, l.temperatura_interna,
    l.fecha, l.hora, l.created_at,
    c.nombre  AS colmena_nombre,
    c.codigo  AS colmena_codigo,
    c.ubicacion
  FROM lecturas l
  JOIN colmenas c ON c.id = l.colmena_id
  $where
  ORDER BY l.fecha DESC, l.hora DESC
  LIMIT ?
";
$types .= "i";
$params[] = $limit;

$stmt = $mysqli->prepare($sql);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$rs = $stmt->get_result();

/* --------- Armar dataset y métricas --------- */
$data = [];
$te_ext = $hu_ext = $te_int = []; // arrays para métricas
while ($r = $rs->fetch_assoc()) {
  $data[] = $r;
  if (is_numeric($r['temperatura_externa'])) $te_ext[] = floatval($r['temperatura_externa']);
  if (is_numeric($r['humedad_externa']))     $hu_ext[] = floatval($r['humedad_externa']);
  if (is_numeric($r['temperatura_interna'])) $te_int[] = floatval($r['temperatura_interna']);
}

/* helpers métricas */
function m_avg($arr){ return count($arr)? array_sum($arr)/count($arr) : null; }
function m_min($arr){ return count($arr)? min($arr) : null; }
function m_max($arr){ return count($arr)? max($arr) : null; }

$metrics = [
  'te_ext_avg' => m_avg($te_ext),
  'te_ext_min' => m_min($te_ext),
  'te_ext_max' => m_max($te_ext),
  'hu_ext_avg' => m_avg($hu_ext),
  'hu_ext_min' => m_min($hu_ext),
  'hu_ext_max' => m_max($hu_ext),
  'te_int_avg' => m_avg($te_int),
  'te_int_min' => m_min($te_int),
  'te_int_max' => m_max($te_int),
];
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8" />
  <title>Cooperativa · Tablero</title>
  <script src="https://cdn.tailwindcss.com"></script>
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined" />
  <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
</head>
<body class="bg-gray-100">
<div class="flex">
  <!-- NAV -->
  <nav class="w-64 h-screen bg-white shadow-md p-4 space-y-2">
    <h2 class="text-xl font-bold mb-4">Panel Apimonitor</h2>
    <?php
      $nav = [
        ['k'=>'estado','t'=>'Estado','href'=>'/estado.html','icon'=>'monitoring'],
        ['k'=>'reportes','t'=>'Reportes','href'=>'/apimonitor/backend/mostrar_colmenas.php','icon'=>'assessment'],
        ['k'=>'coop','t'=>'Cooperativa','href'=>'/apimonitor/backend/coperativa.php','icon'=>'dashboard'],
        ['k'=>'lotes','t'=>'Registro de lote','href'=>'/lotes.html','icon'=>'inventory_2'],
        ['k'=>'umbrales','t'=>'Umbrales','href'=>'/umbrales.html','icon'=>'tune'],
        ['k'=>'calef','t'=>'Calefacción','href'=>'/calefaccion.html','icon'=>'thermostat'],
        ['k'=>'recom','t'=>'Recomendaciones','href'=>'/recomendaciones.html','icon'=>'recommend'],
        ['k'=>'coment','t'=>'Comentarios','href'=>'/comentarios.html','icon'=>'chat'],
      ];
      foreach ($nav as $it):
        $isActive = ($it['k']==='coop');
        $cls = $isActive ? 'bg-blue-200 text-gray-900 font-semibold' : 'hover:bg-gray-100 text-gray-700 font-medium';
    ?>
      <a class="flex items-center gap-3 px-4 py-2 rounded-md <?= $cls ?>" href="<?= htmlspecialchars($it['href']) ?>">
        <span class="material-symbols-outlined"><?= htmlspecialchars($it['icon']) ?></span>
        <span><?= htmlspecialchars($it['t']) ?></span>
      </a>
    <?php endforeach; ?>
  </nav>

  <!-- MAIN -->
  <main class="flex-1 p-8">
    <h1 class="text-2xl font-bold mb-2">Cooperativa · Lecturas</h1>
    <p class="text-gray-600 mb-6">Rango: <?= htmlspecialchars($start_date) ?> → <?= htmlspecialchars($end_date) ?><?= $colmena_id>0?' · Colmena ID '.$colmena_id:'' ?></p>

    <!-- FILTROS -->
    <form class="bg-white p-4 rounded-lg shadow mb-6 flex flex-wrap gap-4 items-end" method="get">
      <div>
        <label class="block text-sm font-medium text-gray-700">Colmena</label>
        <select name="colmena_id" class="border rounded px-3 py-2 min-w-[220px]">
          <option value="0">Todas</option>
          <?php foreach ($colmenas as $c): ?>
            <option value="<?= $c['id'] ?>" <?= $colmena_id==$c['id']?'selected':'' ?>>
              <?= htmlspecialchars($c['codigo'] . ' — ' . ($c['nombre'] ?: 'Sin nombre')) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label class="block text-sm font-medium text-gray-700">Desde</label>
        <input type="date" name="start_date" value="<?= htmlspecialchars($start_date) ?>" class="border rounded px-3 py-2">
      </div>
      <div>
        <label class="block text-sm font-medium text-gray-700">Hasta</label>
        <input type="date" name="end_date" value="<?= htmlspecialchars($end_date) ?>" class="border rounded px-3 py-2">
      </div>
      <div>
        <label class="block text-sm font-medium text-gray-700">Límite</label>
        <input type="number" min="50" max="5000" step="50" name="limit" value="<?= htmlspecialchars($limit) ?>" class="border rounded px-3 py-2 w-28">
      </div>
      <button class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded">Aplicar</button>
    </form>

    <!-- MÉTRICAS -->
    <section class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-6">
      <div class="bg-white rounded-lg shadow p-4">
        <h3 class="font-semibold mb-2">Temperatura Externa (°C)</h3>
        <p class="text-gray-700">Prom: <b><?= $metrics['te_ext_avg']!==null?number_format($metrics['te_ext_avg'],1):'-' ?></b></p>
        <p class="text-gray-700">Mín: <b><?= $metrics['te_ext_min']!==null?number_format($metrics['te_ext_min'],1):'-' ?></b> · Máx: <b><?= $metrics['te_ext_max']!==null?number_format($metrics['te_ext_max'],1):'-' ?></b></p>
      </div>
      <div class="bg-white rounded-lg shadow p-4">
        <h3 class="font-semibold mb-2">Humedad Externa (%)</h3>
        <p class="text-gray-700">Prom: <b><?= $metrics['hu_ext_avg']!==null?number_format($metrics['hu_ext_avg'],1):'-' ?></b></p>
        <p class="text-gray-700">Mín: <b><?= $metrics['hu_ext_min']!==null?number_format($metrics['hu_ext_min'],1):'-' ?></b> · Máx: <b><?= $metrics['hu_ext_max']!==null?number_format($metrics['hu_ext_max'],1):'-' ?></b></p>
      </div>
      <div class="bg-white rounded-lg shadow p-4">
        <h3 class="font-semibold mb-2">Temperatura Interna (°C)</h3>
        <p class="text-gray-700">Prom: <b><?= $metrics['te_int_avg']!==null?number_format($metrics['te_int_avg'],1):'-' ?></b></p>
        <p class="text-gray-700">Mín: <b><?= $metrics['te_int_min']!==null?number_format($metrics['te_int_min'],1):'-' ?></b> · Máx: <b><?= $metrics['te_int_max']!==null?number_format($metrics['te_int_max'],1):'-' ?></b></p>
      </div>
    </section>

    <!-- GRÁFICO (tiempo vs temperaturas) -->
    <section class="bg-white rounded-lg shadow p-4 mb-6">
      <h3 class="font-semibold mb-4">Serie temporal (últimas lecturas)</h3>
      <canvas id="chartTemps" height="100"></canvas>
    </section>

    <!-- TABLA -->
    <section class="bg-white rounded-lg shadow p-4 overflow-x-auto">
      <table class="table-auto w-full border-collapse border border-gray-300 text-sm">
        <thead>
          <tr class="bg-gray-200">
            <th class="border px-3 py-2">ID</th>
            <th class="border px-3 py-2">Colmena</th>
            <th class="border px-3 py-2">Ubicación</th>
            <th class="border px-3 py-2">Temp. Ext (°C)</th>
            <th class="border px-3 py-2">Hum. Ext (%)</th>
            <th class="border px-3 py-2">Temp. Int (°C)</th>
            <th class="border px-3 py-2">Fecha</th>
            <th class="border px-3 py-2">Hora</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($data as $r): ?>
          <tr>
            <td class="border px-3 py-2"><?= htmlspecialchars($r['id']) ?></td>
            <td class="border px-3 py-2">
              <?= htmlspecialchars(($r['colmena_codigo'] ?: 'CLM-'.$r['colmena_id']).' · '.($r['colmena_nombre'] ?: '')) ?>
            </td>
            <td class="border px-3 py-2"><?= htmlspecialchars($r['ubicacion'] ?: '-') ?></td>
            <td class="border px-3 py-2"><?= htmlspecialchars($r['temperatura_externa']) ?></td>
            <td class="border px-3 py-2"><?= htmlspecialchars($r['humedad_externa']) ?></td>
            <td class="border px-3 py-2"><?= htmlspecialchars($r['temperatura_interna']) ?></td>
            <td class="border px-3 py-2"><?= htmlspecialchars($r['fecha']) ?></td>
            <td class="border px-3 py-2"><?= htmlspecialchars($r['hora']) ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </section>
  </main>
</div>

<script>
  // Prepara datos para Chart.js (orden ascendente por fecha/hora)
  const rows = <?php
    // ordenar ascendente para el gráfico
    $asc = $data;
    usort($asc, function($a,$b){
      $da = $a['fecha'].' '.$a['hora'];
      $db = $b['fecha'].' '.$b['hora'];
      return strcmp($da,$db);
    });
    echo json_encode($asc, JSON_UNESCAPED_UNICODE);
  ?>;

  const labels = rows.map(r => `${r.fecha} ${r.hora}`);
  const serieExt = rows.map(r => parseFloat(r.temperatura_externa));
  const serieInt = rows.map(r => parseFloat(r.temperatura_interna));

  const ctx = document.getElementById('chartTemps');
  if (ctx) {
    new Chart(ctx, {
      type: 'line',
      data: {
        labels,
        datasets: [
          { label: 'Temp. Externa', data: serieExt, borderWidth: 2, tension: 0.25 },
          { label: 'Temp. Interna', data: serieInt, borderWidth: 2, tension: 0.25 }
        ]
      },
      options: {
        responsive: true,
        interaction: { mode: 'index', intersect: false },
        scales: {
          x: { ticks: { maxRotation: 0, autoSkip: true, maxTicksLimit: 10 } },
          y: { beginAtZero: false }
        }
      }
    });
  }
</script>
</body>
</html>
