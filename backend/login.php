<?php
// /apimonitor/backend/login.php
declare(strict_types=1);

// --- evita warnings/notice en la salida JSON
ini_set('display_errors','0');
ini_set('log_errors','1');

// --- cookie de sesión bajo /apimonitor
session_set_cookie_params([
  'lifetime' => 0,
  'path'     => '/apimonitor',
  'httponly' => true,
  'samesite' => 'Lax',
]);

// --- inicia buffer para limpiar cualquier salida accidental
ob_start();

require_once __DIR__ . "/../db_config.php";

session_start();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function json_out(array $payload, int $code = 200): void {
  http_response_code($code);
  if (ob_get_length() !== false) { @ob_clean(); }
  echo json_encode($payload, JSON_UNESCAPED_UNICODE);
  exit;
}

// --- lee JSON o x-www-form-urlencoded
$raw = file_get_contents('php://input');
$payload = json_decode($raw, true);
if (!is_array($payload)) $payload = $_POST ?? [];

$email = trim((string)($payload['email'] ?? ''));
$pass  = (string)($payload['password'] ?? $payload['contrasena'] ?? '');

if ($email === '' || $pass === '') {
  json_out(['ok'=>false,'status'=>'error','message'=>'Faltan datos'], 400);
}

// --- busca usuario
$stmt = $mysqli->prepare("SELECT * FROM usuarios WHERE email=? LIMIT 1");
if (!$stmt) {
  json_out(['ok'=>false,'status'=>'error','message'=>'Error preparando consulta'], 500);
}
$stmt->bind_param("s", $email);
$stmt->execute();
$res  = $stmt->get_result();
$user = $res ? $res->fetch_assoc() : null;

if (!$user) {
  json_out(['ok'=>false,'status'=>'error','message'=>'Correo no registrado']);
}

// normaliza campos
$nombre = (string)($user['nombre'] ?? ($user['name'] ?? ''));
$role   = (string)($user['role']   ?? ($user['rol'] ?? 'apicultor'));

// detecta dónde está la contraseña
$pwdCols = ['password_hash','password','contrasena','clave'];
$stored  = '';
foreach ($pwdCols as $c) {
  if (array_key_exists($c, $user) && $user[$c] !== null && $user[$c] !== '') {
    $stored = (string)$user[$c];
    break;
  }
}

// valida contraseña (hash o texto plano legacy)
$ok = false;
if ($stored !== '') {
  $info = password_get_info($stored);
  if (!empty($info['algo'])) {
    $ok = password_verify($pass, $stored);
  } else {
    $ok = hash_equals($stored, $pass);
  }
}
if (!$ok) {
  json_out(['ok'=>false,'status'=>'error','message'=>'Credenciales incorrectas']);
}

// --- resuelve cooperativa_id (si aplica)
$coopId = (int)($user['cooperativa_id'] ?? 0);

// Fallback: si el rol es cooperativa pero no hay vínculo, intenta por email en cooperativas
if (strcasecmp($role, 'cooperativa') === 0 && $coopId === 0) {
  $q = $mysqli->prepare("SELECT id FROM cooperativas WHERE email=? LIMIT 1");
  if ($q) {
    $q->bind_param("s", $email);
    $q->execute();
    $r = $q->get_result()->fetch_assoc();
    if ($r) $coopId = (int)$r['id'];
  }
}

// --- sesión OK
$_SESSION['user_id']         = (int)($user['id'] ?? 0);
$_SESSION['user_name']       = $nombre;
$_SESSION['user_role']       = $role;
$_SESSION['cooperativa_id']  = $coopId; // <- importante para guards por rol

json_out([
  'ok'     => true,
  'status' => 'success',
  'message'=> 'Login correcto',
  'user'   => [
    'id'             => (int)($user['id'] ?? 0),
    'nombre'         => $nombre,
    'email'          => $email,
    'role'           => $role,
    'cooperativa_id' => $coopId,
  ]
]);
