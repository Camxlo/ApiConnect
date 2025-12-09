<?php
// C:\xampp\htdocs\apimonitor\backend\get_lote.php
header('Content-Type: application/json; charset=utf-8');
require __DIR__ . '/boot.php';

$resp = function($arr, $code=200){
  http_response_code($code);
  echo json_encode($arr, JSON_UNESCAPED_UNICODE);
  exit;
};

try {
  $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
  if (defined('PDO::ATTR_EMULATE_PREPARES')) $db->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);

  $codigo = trim($_GET['codigo'] ?? '');
  if ($codigo === '') $resp(['ok'=>false,'error'=>'codigo requerido'], 400);

  // OJO: NO se referencia l.apicultor (ya no existe)
  $sql = "
    SELECT
      l.id, l.codigo, l.origen, l.fecha, l.peso, l.estado,
      l.frascos, l.lote_externo, l.notas, l.created_at, l.apicultor_id,
      COALESCE(u.nombre, u.email) AS apicultor_nombre
    FROM lotes l
    LEFT JOIN usuarios u ON u.id = l.apicultor_id
    WHERE l.codigo = :c
    LIMIT 1
  ";
  $st = $db->prepare($sql);
  $st->execute([':c'=>$codigo]);
  $row = $st->fetch(PDO::FETCH_ASSOC);

  if (!$row) $resp(['ok'=>false,'error'=>'No encontrado'], 404);

  // Compatibilidad con front antiguo que leía "apicultor"
  $row['apicultor'] = $row['apicultor_nombre'];

  $resp(['ok'=>true,'lote'=>$row]);
} catch (Throwable $e) {
  $resp(['ok'=>false,'error'=>'Servidor','detail'=>$e->getMessage()],500);
}
