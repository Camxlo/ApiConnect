<?php
// C:\xampp\htdocs\apimonitor\backend\cosechar_colmena.php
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

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
  http_response_code(405);
  echo json_encode(['ok'=>false,'error'=>'Method not allowed']); exit;
}

// Lee JSON o POST
$raw = file_get_contents('php://input');
$js  = json_decode($raw, true) ?: $_POST;
$id    = isset($js['id']) ? (int)$js['id'] : (isset($_GET['id']) ? (int)$_GET['id'] : 0);
$fecha = $js['fecha_cosecha'] ?? null;

if ($id <= 0) { http_response_code(400); echo json_encode(['ok'=>false,'error'=>'id inválido']); exit; }

try {
  if (!isset($mysqli)) { throw new RuntimeException('Sin conexión mysqli (revisa db_config.php/boot.php)'); }
  $fechaSql = $fecha ? (new DateTime($fecha))->format('Y-m-d H:i:s') : date('Y-m-d H:i:s');

  $sql = "UPDATE colmenas
            SET cosechada = 1, fecha_cosecha = ?, usuario_cosecha = ?
          WHERE id = ? AND apicultor_id = ?";
  $stmt = $mysqli->prepare($sql);
  if (!$stmt) { throw new RuntimeException('No se pudo preparar el UPDATE'); }
  $stmt->bind_param("siii", $fechaSql, $uid, $id, $uid);
  $stmt->execute();

  if ($stmt->affected_rows === 0) {
    http_response_code(404);
    echo json_encode(['ok'=>false,'error'=>'Colmena no encontrada o no pertenece al usuario']); exit;
  }

  echo json_encode(['ok'=>true,'id'=>$id,'cosechada'=>1,'fecha_cosecha'=>$fechaSql]);
} catch (Throwable $e) {
  http_response_code(500);
  echo json_encode(['ok'=>false,'error'=>$e->getMessage()]);
}
