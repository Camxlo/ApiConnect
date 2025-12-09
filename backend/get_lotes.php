<?php
// /apimonitor/backend/get_lotes.php
header('Content-Type: application/json; charset=utf-8');
require __DIR__ . '/boot.php';

$resp = function($arr,$code=200){ http_response_code($code); echo json_encode($arr, JSON_UNESCAPED_UNICODE); exit; };

try{
  $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
  if (defined('PDO::ATTR_EMULATE_PREPARES')) $db->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);

  // Filtros
  $desde = $_GET['desde'] ?? null;
  $hasta = $_GET['hasta'] ?? null;
  $q     = trim($_GET['q'] ?? '');
  // Si no viene apicultor_id, usamos el de la sesión
  $user = require_login();
  $apicultor_id = isset($_GET['apicultor_id']) ? (int)$_GET['apicultor_id'] : (int)$user['id'];

  $where = [];
  $params = [];

  if ($apicultor_id > 0) { $where[] = 'apicultor_id = :uid'; $params[':uid'] = $apicultor_id; }
  if ($desde)            { $where[] = 'fecha >= :d';        $params[':d']   = $desde; }
  if ($hasta)            { $where[] = 'fecha <= :h';        $params[':h']   = $hasta; }
  if ($q !== '') {
    $where[] = '(codigo LIKE :q OR origen LIKE :q OR lote_externo LIKE :q)';
    $params[':q'] = "%{$q}%";
  }

  $sql = "SELECT id, codigo, origen, fecha, peso, estado, frascos, lote_externo, notas, apicultor_id, created_at
          FROM lotes";
  if ($where) $sql .= ' WHERE '.implode(' AND ', $where);
  $sql .= ' ORDER BY fecha DESC, created_at DESC';

  $st = $db->prepare($sql);
  foreach($params as $k=>$v){ $st->bindValue($k,$v); }
  $st->execute();
  $rows = $st->fetchAll(PDO::FETCH_ASSOC);

  $resp(['ok'=>true,'rows'=>$rows]);
}catch(Throwable $e){
  $resp(['ok'=>false,'error'=>'Servidor','detail'=>$e->getMessage()],500);
}
