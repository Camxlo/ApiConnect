<?php
// /apimonitor/backend/require_role.php
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
header('X-Role-Guard: 1');

function _respond_json(int $status, string $msg, array $extra = []): void {
  if (!headers_sent()) {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
  }
  echo json_encode(array_merge(['ok'=>false,'message'=>$msg], $extra));
  exit;
}

function current_user(): array {
  return [
    'id'             => (int)($_SESSION['user_id']   ?? 0),
    'nombre'         =>        $_SESSION['user_name']?? '',
    'role'           =>        $_SESSION['user_role']?? '',
    'cooperativa_id' => isset($_SESSION['cooperativa_id']) ? (int)$_SESSION['cooperativa_id'] : null,
  ];
}

function require_login(): array {
  if (!isset($_SESSION['user_id'])) {
    _respond_json(401, 'No autenticado');
  }
  return current_user();
}

/**
 * Protege un endpoint por rol. Ejemplos:
 *   $u = require_role('cooperativa');
 *   $u = require_role(['admin','operador']);
 */
function require_role($roles): array {
  $u = require_login();

  $want = is_array($roles) ? $roles : [$roles];
  $want = array_map(fn($r)=> strtolower(trim((string)$r)), $want);

  $role = strtolower((string)($u['role'] ?? ''));
  if (!in_array($role, $want, true)) {
    _respond_json(403, 'No autorizado', ['role'=>$role, 'requires'=>$want]);
  }

  // Para cooperativa, valida que tenga vínculo
  if (in_array('cooperativa', $want, true) && empty($u['cooperativa_id'])) {
    _respond_json(403, 'No autorizado (cooperativa requerida)');
  }

  return $u;
}
