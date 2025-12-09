<?php
header('Content-Type: application/json; charset=utf-8');
require __DIR__ . '/boot.php';

try {
  $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
  if (defined('PDO::ATTR_EMULATE_PREPARES')) $db->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);

  $user = require_login();
  $apicultor_id = (int)$user['id'];

  $colmena_id = isset($_GET['colmena_id']) ? (int)$_GET['colmena_id'] : 0;
  if ($colmena_id <= 0) { http_response_code(400); echo json_encode(['ok'=>false,'error'=>'colmena_id requerido']); exit; }

  // Dueño
  $st = $db->prepare("SELECT 1 FROM colmenas WHERE id=? AND apicultor_id=? LIMIT 1");
  $st->execute([$colmena_id, $apicultor_id]);
  if (!$st->fetch()) { http_response_code(403); echo json_encode(['ok'=>false,'error'=>'No autorizado']); exit; }

  // Preferir umbrales específicos de esa colmena
  $st = $db->prepare("SELECT id, apicultor_id, colmena_id,
                             temp_ext_min, temp_ext_max,
                             temp_int_min, temp_int_max,
                             hum_min, hum_max, created_at, updated_at
                        FROM umbrales
                       WHERE apicultor_id=? AND colmena_id=?
                       LIMIT 1");
  $st->execute([$apicultor_id, $colmena_id]);
  $row = $st->fetch(PDO::FETCH_ASSOC);

  // Si no tiene, tomar el último umbral del usuario (cualquiera de sus colmenas)
  if (!$row) {
    $st = $db->prepare("SELECT id, apicultor_id, colmena_id,
                               temp_ext_min, temp_ext_max,
                               temp_int_min, temp_int_max,
                               hum_min, hum_max, created_at, updated_at
                          FROM umbrales
                         WHERE apicultor_id=?
                         ORDER BY updated_at DESC
                         LIMIT 1");
    $st->execute([$apicultor_id]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
  }

  echo json_encode(['ok'=>true,'rows'=>$row?[$row]:[]]);
} catch (Throwable $e) {
  http_response_code(500);
  echo json_encode(['ok'=>false,'error'=>'Servidor','detail'=>$e->getMessage()]);
}
