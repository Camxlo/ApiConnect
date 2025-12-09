<?php
header('Content-Type: application/json; charset=utf-8');
require __DIR__ . '/boot.php';

$resp = function($arr,$code=200){
  http_response_code($code);
  echo json_encode($arr, JSON_UNESCAPED_UNICODE);
  exit;
};

try {
  // PDO seguro
  $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
  if (defined('PDO::ATTR_EMULATE_PREPARES')) $db->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);

  // Usuario de sesión (apicultor actual)
  $user = require_login();
  $apicultor_id = (int)$user['id'];

  // Entradas (JSON o form)
  $in = json_decode(file_get_contents('php://input'), true);
  if (!is_array($in)) { $in = $_POST; }

  $origen   = trim($in['origen'] ?? '');
  $fecha    = trim($in['fecha']  ?? '');
  $peso     = (isset($in['peso']) && $in['peso'] !== '') ? (float)$in['peso'] : null;
  $frascos  = isset($in['frascos']) ? (int)$in['frascos'] : 0;
  $estado   = trim($in['estado'] ?? 'Activo');
  $loteext  = trim($in['loteext'] ?? '');
  $notas    = trim($in['notas'] ?? '');

  // Validaciones mínimas
  $errs = [];
  if ($origen==='') $errs[] = 'Origen requerido';
  if ($fecha==='')  $errs[] = 'Fecha requerida';
  if (!is_null($peso) && $peso < 0) $errs[] = 'Peso inválido';
  if ($errs) $resp(['ok'=>false,'error'=>implode(', ', $errs)], 422);

  // Año base (del campo fecha, o año actual)
  $y = preg_match('/^\d{4}/', $fecha) ? substr($fecha,0,4) : date('Y');

  // Siguiente correlativo del año (robusto)
  $st = $db->prepare("
    SELECT LPAD(CAST(COALESCE(MAX(CAST(SUBSTRING_INDEX(codigo,'-',-1) AS UNSIGNED)), 0) + 1 AS CHAR), 3, '0')
    FROM lotes
    WHERE codigo LIKE CONCAT(:y, '-%')
  ");
  $st->execute([':y'=>$y]);
  $seq = $st->fetchColumn() ?: '001';
  $codigo = "{$y}-{$seq}";

  // INSERT acorde al nuevo esquema (SIN 'apicultor')
  $sql = "INSERT INTO lotes
            (codigo, nombre, origen, fecha, peso, estado, frascos, lote_externo, notas, apicultor_id, created_at)
          VALUES
            (:codigo, :nombre, :origen, :fecha, :peso, :estado, :frascos, :loteext, :notas, :uid, NOW())";
  $st = $db->prepare($sql);
  $st->bindValue(':codigo', $codigo, PDO::PARAM_STR);
  $st->bindValue(':nombre', $origen, PDO::PARAM_STR); // usamos 'origen' como nombre
  $st->bindValue(':origen', $origen, PDO::PARAM_STR);
  $st->bindValue(':fecha',  $fecha,  PDO::PARAM_STR);
  is_null($peso) ? $st->bindValue(':peso', null, PDO::PARAM_NULL) : $st->bindValue(':peso', $peso);
  $st->bindValue(':estado', $estado, PDO::PARAM_STR);
  $st->bindValue(':frascos', $frascos, PDO::PARAM_INT);
  $st->bindValue(':loteext', $loteext !== '' ? $loteext : null, $loteext !== '' ? PDO::PARAM_STR : PDO::PARAM_NULL);
  $st->bindValue(':notas',   $notas   !== '' ? $notas   : null, $notas   !== '' ? PDO::PARAM_STR : PDO::PARAM_NULL);
  $st->bindValue(':uid', $apicultor_id, PDO::PARAM_INT);
  $st->execute();

  $resp(['ok'=>true, 'codigo'=>$codigo, 'id'=>$db->lastInsertId(), 'apicultor_id'=>$apicultor_id]);
} catch (Throwable $e) {
  $resp(['ok'=>false,'error'=>'Servidor','detail'=>$e->getMessage()],500);
}
