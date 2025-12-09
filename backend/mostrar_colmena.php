<?php
// C:\xampp\htdocs\apimonitor\backend\mostrar_colmena.php
declare(strict_types=1);

ini_set('display_errors','0');
error_reporting(E_ALL & ~E_NOTICE & ~E_WARNING);
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/boot.php';
if (session_status() !== PHP_SESSION_ACTIVE) { session_start(); }

// --- verificación de sesión silenciosa ---
function current_user_id(): int {
  $cands = [
    'user_id','id','uid','id_usuario','apicultor_id',
    ['user','id'], ['user','user_id'], ['usuario','id'], ['usuario','user_id']
  ];
  foreach ($cands as $k) {
    if (is_array($k)) { $a=$k[0]; $b=$k[1];
      if (isset($_SESSION[$a]) && is_array($_SESSION[$a]) && isset($_SESSION[$a][$b])) {
        $v = (int)$_SESSION[$a][$b]; if ($v>0) return $v;
      }
    } else if (isset($_SESSION[$k])) {
      $v = (int)$_SESSION[$k]; if ($v>0) return $v;
    }
  }
  return 0;
}

$uid = current_user_id();
if ($uid <= 0) { http_response_code(401); echo json_encode(['ok'=>false,'error'=>'No autenticado']); exit; }

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) { http_response_code(400); echo json_encode(['ok'=>false,'error'=>'Parámetro id requerido']); exit; }

try {
  if (!isset($mysqli)) { throw new RuntimeException('Sin conexión mysqli (revisa db_config.php/boot.php)'); }

  $sql = "SELECT id, codigo, nombre, ubicacion, apicultor_id,
                 dias_estimados_cosecha, cosechada, fecha_cosecha, created_at
          FROM colmenas
          WHERE id = ? AND apicultor_id = ?";

  $stmt = $mysqli->prepare($sql);
  if (!$stmt) { throw new RuntimeException("No se pudo preparar el SELECT."); }
  $stmt->bind_param("ii", $id, $uid);
  $stmt->execute();

  $res = $stmt->get_result();
  $row = $res->fetch_assoc();

  if (!$row) { http_response_code(404); echo json_encode(['ok'=>false,'error'=>'Colmena no encontrada o no pertenece al usuario']); exit; }

  // Normaliza tipos
  $row['id'] = (int)$row['id'];
  $row['apicultor_id'] = (int)$row['apicultor_id'];
  $row['dias_estimados_cosecha'] = $row['dias_estimados_cosecha'] !== null ? (int)$row['dias_estimados_cosecha'] : null;
  $row['cosechada'] = (int)$row['cosechada'];

  echo json_encode(['ok'=>true,'data'=>$row]);
} catch (Throwable $e) {
  http_response_code(500);
  echo json_encode(['ok'=>false,'error'=>$e->getMessage()]);
}
