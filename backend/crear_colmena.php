<?php
// C:\xampp\htdocs\apimonitor\backend\crear_colmena.php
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

// --- leer JSON o POST ---
$raw     = file_get_contents('php://input');
$payload = json_decode($raw, true) ?: $_POST;

$nombre    = trim($payload['nombre'] ?? '');
$ubicacion = trim($payload['ubicacion'] ?? '');
$codigo    = trim($payload['codigo'] ?? '');
$dias      = $payload['dias_estimados_cosecha'] ?? null;
if ($dias === '' || $dias === null) { $dias = null; } else { $dias = max(0, (int)$dias); }

if ($nombre === '') { http_response_code(400); echo json_encode(['ok'=>false,'error'=>'El nombre es obligatorio']); exit; }

try {
  if (!isset($mysqli)) { throw new RuntimeException('Sin conexión mysqli (revisa db_config.php/boot.php)'); }

  // Generar código si no viene
  if ($codigo === '') {
    $q = $mysqli->query("SELECT MAX(CAST(SUBSTRING_INDEX(codigo, '-', -1) AS UNSIGNED)) AS maxnum
                         FROM colmenas
                         WHERE codigo LIKE 'CLM-%'");
    $row  = $q ? $q->fetch_assoc() : null;
    $next = (int)($row['maxnum'] ?? 0) + 1;
    $codigo = 'CLM-' . str_pad((string)$next, 5, '0', STR_PAD_LEFT);
  }

  if ($dias === null) {
    $sql = "INSERT INTO colmenas
              (codigo, nombre, ubicacion, apicultor_id, dias_estimados_cosecha, cosechada, created_at)
            VALUES (?, ?, ?, ?, NULL, 0, NOW())";
    $stmt = $mysqli->prepare($sql);
    if (!$stmt) { throw new RuntimeException('No se pudo preparar INSERT (NULL)'); }
    $stmt->bind_param("sssi", $codigo, $nombre, $ubicacion, $uid);
  } else {
    $sql = "INSERT INTO colmenas
              (codigo, nombre, ubicacion, apicultor_id, dias_estimados_cosecha, cosechada, created_at)
            VALUES (?, ?, ?, ?, ?, 0, NOW())";
    $stmt = $mysqli->prepare($sql);
    if (!$stmt) { throw new RuntimeException('No se pudo preparar INSERT'); }
    $stmt->bind_param("sssii", $codigo, $nombre, $ubicacion, $uid, $dias);
  }

  $stmt->execute();
  echo json_encode(['ok'=>true, 'id'=>(int)$stmt->insert_id, 'codigo'=>$codigo]);
} catch (Throwable $e) {
  http_response_code(500);
  echo json_encode(['ok'=>false,'error'=>$e->getMessage()]);
}
