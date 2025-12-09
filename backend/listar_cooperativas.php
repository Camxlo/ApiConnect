<?php
// /apimonitor/backend/listar_cooperativas.php
require_once __DIR__ . "/../db_config.php";
header("Content-Type: application/json; charset=utf-8");
// evita caché de navegador/proxy
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");
header("Expires: 0");

// (opcional) filtro ?q=
$q = trim($_GET['q'] ?? '');
if ($q !== '') {
  $like = '%' . $mysqli->real_escape_string($q) . '%';
  $stmt = $mysqli->prepare("SELECT id, codigo, nombre FROM cooperativas
                            WHERE nombre LIKE ? OR codigo LIKE ?
                            ORDER BY nombre ASC");
  $stmt->bind_param("ss", $like, $like);
  $stmt->execute();
  $res = $stmt->get_result();
} else {
  $res = $mysqli->query("SELECT id, codigo, nombre FROM cooperativas ORDER BY nombre ASC");
}

$rows = [];
while ($r = $res->fetch_assoc()) $rows[] = $r;
echo json_encode(["ok"=>true, "rows"=>$rows]);
