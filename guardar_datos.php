<?php
// guardar_datos.php
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

// Solo POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
  http_response_code(405);
  echo json_encode(['ok' => false, 'error' => 'Método no permitido']);
  exit;
}

// ---------- CONFIG BD (XAMPP) ----------
$DB_HOST = '127.0.0.1';     // este archivo corre en el PC del XAMPP
$DB_USER = 'root';
$DB_PASS = '';              // por defecto en XAMPP
$DB_NAME = 'apimonitor';

// ---------- LECTURA DE CAMPOS ----------
$colmena_id           = isset($_POST['colmena_id']) ? intval($_POST['colmena_id']) : null;
$temperatura_externa  = isset($_POST['temperatura_externa']) ? floatval($_POST['temperatura_externa']) : null;
$humedad              = isset($_POST['humedad']) ? floatval($_POST['humedad']) : null;
$temperatura_interna  = isset($_POST['temperatura_interna']) ? floatval($_POST['temperatura_interna']) : null;
$co2_level            = isset($_POST['co2_level']) ? strtoupper(trim($_POST['co2_level'])) : null;

// Validaciones mínimas
if ($colmena_id === null || $co2_level === null ||
    $temperatura_externa === null || $temperatura_interna === null || $humedad === null) {
  http_response_code(400);
  echo json_encode(['ok' => false, 'error' => 'Campos requeridos faltantes']);
  exit;
}

$co2_allowed = ['VL','LO','MD','HI','VH']; // mapeo del sketch
if (!in_array($co2_level, $co2_allowed, true)) {
  http_response_code(400);
  echo json_encode(['ok' => false, 'error' => 'co2_level inválido']);
  exit;
}

// Conexión
$mysqli = @new mysqli($DB_HOST, $DB_USER, $DB_PASS, $DB_NAME);
if ($mysqli->connect_errno) {
  http_response_code(500);
  echo json_encode(['ok' => false, 'error' => 'No se pudo conectar a MySQL', 'detail' => $mysqli->connect_error]);
  exit;
}
$mysqli->set_charset('utf8mb4');

// (Opcional) comprobar que la colmena existe para evitar error de FK
$chk = $mysqli->prepare("SELECT 1 FROM colmenas WHERE id=? LIMIT 1");
$chk->bind_param('i', $colmena_id);
$chk->execute();
$chk->store_result();
if ($chk->num_rows === 0) {
  $chk->close();
  http_response_code(400);
  echo json_encode(['ok' => false, 'error' => 'colmena_id no existe']);
  $mysqli->close();
  exit;
}
$chk->close();

// Insert
$sql = "INSERT INTO lecturas
        (colmena_id, temperatura_externa, humedad, temperatura_interna, co2_level)
        VALUES (?, ?, ?, ?, ?)";
$stmt = $mysqli->prepare($sql);
if (!$stmt) {
  http_response_code(500);
  echo json_encode(['ok' => false, 'error' => 'Error preparando consulta']);
  $mysqli->close();
  exit;
}
$stmt->bind_param('iddis', $colmena_id, $temperatura_externa, $humedad, $temperatura_interna, $co2_level);

if ($stmt->execute()) {
  echo json_encode(['ok' => true, 'id' => $stmt->insert_id]);
} else {
  http_response_code(500);
  echo json_encode(['ok' => false, 'error' => 'Error al insertar', 'detail' => $stmt->error]);
}

$stmt->close();
$mysqli->close();
