<?php
// /apimonitor/backend/listar_colmenas.php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

// Inicia sesión solo si hace falta (evita notice “session already active”)
if (session_status() !== PHP_SESSION_ACTIVE) {
  session_set_cookie_params([
    'lifetime' => 0,
    'path'     => '/apimonitor',
    'httponly' => true,
    'samesite' => 'Lax'
  ]);
  session_start();
}

require_once __DIR__ . "/../db_config.php"; // Debe exponer $mysqli (mysqli)

if (!isset($mysqli) || !($mysqli instanceof mysqli)) {
  http_response_code(500);
  echo json_encode(['ok'=>false,'error'=>'DB no inicializada']);
  exit;
}
$mysqli->set_charset('utf8mb4');

// === Usuario en sesión ===
$userId = (int)($_SESSION['user_id'] ?? ($_SESSION['user']['id'] ?? 0));
$role   = strtolower((string)($_SESSION['user_role'] ?? ($_SESSION['user']['rol'] ?? '')));

if (!$userId) {
  http_response_code(401);
  echo json_encode(['ok'=>false,'error'=>'No autenticado']);
  exit;
}

// Parámetros GET (opcionales, para compatibilidad con el front)
$mineParam   = isset($_GET['mine']) ? (int)$_GET['mine'] : null;           // no se usa, pero no molesta
$reqApiId    = isset($_GET['apicultor_id']) ? (int)$_GET['apicultor_id'] : null;

// Si es cooperativa, resolvemos su cooperativa_id
$coopId = null;
if ($role === 'cooperativa') {
  $q = $mysqli->prepare("SELECT cooperativa_id FROM usuarios WHERE id=? LIMIT 1");
  if (!$q) {
    http_response_code(500);
    echo json_encode(['ok'=>false,'error'=>'Error preparando consulta coopId']);
    exit;
  }
  $q->bind_param("i", $userId);
  $q->execute();
  $row = $q->get_result()->fetch_assoc();
  $coopId = $row ? (int)$row['cooperativa_id'] : null;
}

// Subconsulta: última lectura por colmena
$latestSql = "
  SELECT l1.*
  FROM lecturas l1
  JOIN (
    SELECT colmena_id, MAX(timestamp_lectura) AS max_ts
    FROM lecturas
    GROUP BY colmena_id
  ) m ON m.colmena_id = l1.colmena_id AND m.max_ts = l1.timestamp_lectura
";

// --- Construcción de consulta según rol ---
$stmt = null;

if ($role === 'apicultor') {
  // Seguridad: un apicultor solo puede pedir sus colmenas.
  if ($reqApiId !== null && $reqApiId !== $userId) {
    http_response_code(403);
    echo json_encode(['ok'=>false,'error'=>'No autorizado para ese apicultor_id']);
    exit;
  }

  $sql = "
    SELECT
      c.id, c.codigo, c.nombre, c.ubicacion,
      c.dias_estimados_cosecha, c.cosechada, c.fecha_cosecha, c.created_at,
      l.temperatura_interna, l.temperatura_externa, l.humedad, l.co2_level, l.timestamp_lectura
    FROM colmenas c
    LEFT JOIN ($latestSql) l ON l.colmena_id = c.id
    WHERE c.apicultor_id = ?
    ORDER BY c.id ASC
  ";
  $stmt = $mysqli->prepare($sql);
  if (!$stmt) {
    http_response_code(500);
    echo json_encode(['ok'=>false,'error'=>'Error preparando consulta (apicultor)']);
    exit;
  }
  $stmt->bind_param("i", $userId);

} elseif ($role === 'cooperativa' && $coopId) {

  // Si pasan apicultor_id, filtramos a ese apicultor PERO dentro de la misma cooperativa
  if ($reqApiId !== null) {
    $sql = "
      SELECT
        c.id, c.codigo, c.nombre, c.ubicacion,
        c.dias_estimados_cosecha, c.cosechada, c.fecha_cosecha, c.created_at,
        l.temperatura_interna, l.temperatura_externa, l.humedad, l.co2_level, l.timestamp_lectura,
        u.nombre AS apicultor
      FROM colmenas c
      JOIN usuarios u ON u.id = c.apicultor_id
      LEFT JOIN ($latestSql) l ON l.colmena_id = c.id
      WHERE u.cooperativa_id = ? AND c.apicultor_id = ?
      ORDER BY c.id ASC
    ";
    $stmt = $mysqli->prepare($sql);
    if (!$stmt) {
      http_response_code(500);
      echo json_encode(['ok'=>false,'error'=>'Error preparando consulta (coop + filtro apicultor)']);
      exit;
    }
    $stmt->bind_param("ii", $coopId, $reqApiId);

  } else {
    // Todas las colmenas de la cooperativa
    $sql = "
      SELECT
        c.id, c.codigo, c.nombre, c.ubicacion,
        c.dias_estimados_cosecha, c.cosechada, c.fecha_cosecha, c.created_at,
        l.temperatura_interna, l.temperatura_externa, l.humedad, l.co2_level, l.timestamp_lectura,
        u.nombre AS apicultor
      FROM colmenas c
      JOIN usuarios u ON u.id = c.apicultor_id
      LEFT JOIN ($latestSql) l ON l.colmena_id = c.id
      WHERE u.cooperativa_id = ?
      ORDER BY c.id ASC
    ";
    $stmt = $mysqli->prepare($sql);
    if (!$stmt) {
      http_response_code(500);
      echo json_encode(['ok'=>false,'error'=>'Error preparando consulta (coop)']);
      exit;
    }
    $stmt->bind_param("i", $coopId);
  }

} else {
  http_response_code(403);
  echo json_encode(['ok'=>false,'error'=>'Rol sin permisos']);
  exit;
}

// --- Ejecuta y responde ---
$stmt->execute();
$res = $stmt->get_result();

$rows = [];
while ($r = $res->fetch_assoc()) {
  $rows[] = [
    'id'        => (int)$r['id'],
    'codigo'    => $r['codigo'],
    'nombre'    => $r['nombre'],
    'ubicacion' => $r['ubicacion'],

    // Campos de estado/cosecha
    'dias_estimados_cosecha' => isset($r['dias_estimados_cosecha']) ? (int)$r['dias_estimados_cosecha'] : null,
    'cosechada'              => isset($r['cosechada']) ? (int)$r['cosechada'] : 0,
    'fecha_cosecha'          => $r['fecha_cosecha'] ?? null,
    'created_at'             => $r['created_at'] ?? null,

    // Última lectura (si existe)
    'temperatura_interna'  => isset($r['temperatura_interna'])  ? (float)$r['temperatura_interna']  : null,
    'temperatura_externa'  => isset($r['temperatura_externa'])  ? (float)$r['temperatura_externa']  : null,
    'humedad'              => isset($r['humedad'])               ? (float)$r['humedad']              : null,
    'co2_level'            => $r['co2_level'] ?? null,
    'timestamp_lectura'    => $r['timestamp_lectura'] ?? null,

    // Alias (compatibilidad con front)
    'ti'  => isset($r['temperatura_interna']) ? (float)$r['temperatura_interna'] : null,
    'te'  => isset($r['temperatura_externa']) ? (float)$r['temperatura_externa'] : null,
    'hum' => isset($r['humedad']) ? (float)$r['humedad'] : null,
    'co2' => $r['co2_level'] ?? null,
    'ts'  => $r['timestamp_lectura'] ?? null,

    'apicultor' => $r['apicultor'] ?? null
  ];
}

echo json_encode(['ok'=>true, 'rows'=>$rows]);
