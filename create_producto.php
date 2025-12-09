<?php
require_once __DIR__ . "/db_config.php";
header('Content-Type: application/json; charset=utf-8');

$lote_id = intval($_POST['lote_id'] ?? $_GET['lote_id'] ?? 0);
$nombre  = trim($_POST['nombre'] ?? $_GET['nombre'] ?? '');
$desc    = trim($_POST['descripcion'] ?? $_GET['descripcion'] ?? '');

if ($lote_id<=0 || $nombre==='') { http_response_code(400); echo json_encode(["ok"=>false,"error"=>"Datos requeridos"]); exit; }

$stmt = $mysqli->prepare("INSERT INTO productos (lote_id, nombre, descripcion) VALUES (?,?,?)");
$stmt->bind_param("iss", $lote_id, $nombre, $desc);
$stmt->execute();

echo json_encode(["ok"=>true,"id"=>$stmt->insert_id]);
