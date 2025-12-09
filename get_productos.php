<?php
require_once __DIR__ . "/db_config.php";
header('Content-Type: application/json; charset=utf-8');

$lote_id = intval($_GET['lote_id'] ?? 0);

if ($lote_id>0) {
  $stmt = $mysqli->prepare("SELECT * FROM productos WHERE lote_id=? ORDER BY created_at DESC");
  $stmt->bind_param("i",$lote_id);
  $stmt->execute();
  $res = $stmt->get_result();
} else {
  $res = $mysqli->query("SELECT * FROM productos ORDER BY created_at DESC");
}

$data = [];
while ($r = $res->fetch_assoc()) $data[] = $r;
echo json_encode(["ok"=>true,"data"=>$data]);
