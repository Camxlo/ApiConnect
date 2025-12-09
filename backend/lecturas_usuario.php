<?php
// /apimonitor/backend/lecturas_usuario.php
declare(strict_types=1);
require_once __DIR__ . "/../db_config.php";

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

session_start();
if (empty($_SESSION['user_id']) && empty($_SESSION['user']['id'])) {
  http_response_code(401);
  echo json_encode(['ok'=>false,'message'=>'No autenticado']);
  exit;
}

// lee params
$apicultor_id = isset($_GET['apicultor_id']) ? (int)$_GET['apicultor_id'] : (int)($_SESSION['user']['id'] ?? $_SESSION['user_id']);
$from = trim($_GET['from'] ?? '');
$to   = trim($_GET['to']   ?? '');

// normaliza fechas a límites del día
$from_ts = null; $to_ts = null;
if ($from !== '') {
  $d = date_create($from);
  if ($d) $from_ts = $d->format('Y-m-d 00:00:00');
}
if ($to !== '') {
  $d = date_create($to);
  if ($d) $to_ts = $d->format('Y-m-d 23:59:59');
}

// SQL
$sql = "
  SELECT
    l.id,
    l.colmena_id,
    c.nombre     AS colmena_nombre,
    l.temperatura_interna,
    l.temperatura_externa,
    l.humedad,
    l.co2_level,
    l.timestamp_lectura
  FROM lecturas l
  INNER JOIN colmenas c ON c.id = l.colmena_id
  WHERE c.apicultor_id = ?
";
$params = [$apicultor_id];
$types  = "i";

if ($from_ts) { $sql .= " AND l.timestamp_lectura >= ?"; $params[] = $from_ts; $types .= "s"; }
if ($to_ts)   { $sql .= " AND l.timestamp_lectura <= ?"; $params[] = $to_ts;   $types .= "s"; }

$sql .= " ORDER BY l.timestamp_lectura DESC LIMIT 2000";

$stmt = $mysqli->prepare($sql);
if (!$stmt) {
  http_response_code(500);
  echo json_encode(['ok'=>false,'message'=>'Error preparando consulta']);
  exit;
}

$stmt->bind_param($types, ...$params);
$stmt->execute();
$res = $stmt->get_result();

$rows = [];
while ($row = $res->fetch_assoc()) {
  $rows[] = [
    'id'                   => (int)$row['id'],
    'colmena_id'           => (int)$row['colmena_id'],
    'colmena_nombre'       => $row['colmena_nombre'],
    'temperatura_interna'  => is_null($row['temperatura_interna']) ? null : (float)$row['temperatura_interna'],
    'temperatura_externa'  => is_null($row['temperatura_externa']) ? null : (float)$row['temperatura_externa'],
    'humedad'              => is_null($row['humedad']) ? null : (int)$row['humedad'],
    'co2_level'            => $row['co2_level'],
    'timestamp_lectura'    => $row['timestamp_lectura'],
  ];
}

echo json_encode(['ok'=>true,'rows'=>$rows], JSON_UNESCAPED_UNICODE);
