<?php
// /apimonitor/backend/session_check.php
declare(strict_types=1);

ini_set('display_errors','0');
ini_set('log_errors','1');

session_set_cookie_params([
  'lifetime' => 0,
  'path'     => '/apimonitor',
  'httponly' => true,
  'samesite' => 'Lax',
]);
session_start();

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$user = null;

if (!empty($_SESSION['user']) && is_array($_SESSION['user'])) {
  $u = $_SESSION['user'];
  $role = strtolower(trim((string)($u['role'] ?? $u['rol'] ?? $_SESSION['user_role'] ?? '')));
  if ($role === '') $role = 'apicultor';

  $user = [
    'id'             => (int)($u['id'] ?? ($_SESSION['user_id'] ?? 0)),
    'nombre'         => (string)($u['nombre'] ?? $u['name'] ?? ($_SESSION['user_name'] ?? '')),
    'email'          => (string)($u['email']  ?? ($_SESSION['user_email'] ?? '')),
    // devolvemos ambos por compatibilidad
    'role'           => $role,
    'rol'            => $role,
    'cooperativa_id' => (int)   ($u['cooperativa_id'] ?? ($_SESSION['cooperativa_id'] ?? 0)),
  ];
} elseif (!empty($_SESSION['user_id'])) {
  $role = strtolower(trim((string)($_SESSION['user_role'] ?? '')));
  if ($role === '') $role = 'apicultor';

  $user = [
    'id'             => (int)($_SESSION['user_id'] ?? 0),
    'nombre'         => (string)($_SESSION['user_name']  ?? ''),
    'email'          => (string)($_SESSION['user_email'] ?? ''),
    'role'           => $role,
    'rol'            => $role,
    'cooperativa_id' => (int)   ($_SESSION['cooperativa_id'] ?? 0),
  ];
}

if (!$user) {
  http_response_code(401);
  echo json_encode(['ok'=>false, 'message'=>'No autenticado'], JSON_UNESCAPED_UNICODE);
  exit;
}

echo json_encode(['ok'=>true, 'user'=>$user], JSON_UNESCAPED_UNICODE);
