<?php
// C:\xampp\htdocs\apimonitor\backend\coop_listar_comentarios.php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');

require __DIR__ . '/boot.php';

$fail = function(string $msg, int $code=400){
  http_response_code($code);
  echo json_encode(['ok'=>false, 'error'=>$msg], JSON_UNESCAPED_UNICODE);
  exit;
};

try {
  $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
  if (defined('PDO::ATTR_EMULATE_PREPARES')) {
    // Podemos dejarla en false; la query no reutiliza placeholders
    $db->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
  }

  // Debe estar logueado y ser cooperativa
  $u = require_login(); // ['id','rol'|'role','cooperativa_id',...]
  $rol = strtolower((string)($u['rol'] ?? $u['role'] ?? ''));
  if ($rol !== 'cooperativa') $fail('No autorizado', 403);

  $coop_id = (int)($u['cooperativa_id'] ?? 0);
  if ($coop_id <= 0) $fail('Cooperativa no asignada al usuario', 400);

  // Filtros
  $apicultor_id = isset($_GET['apicultor_id']) ? (int)$_GET['apicultor_id'] : 0;
  $limit  = isset($_GET['limit'])  ? max(1, min(200, (int)$_GET['limit'])) : 100;
  $offset = isset($_GET['offset']) ? max(0, (int)$_GET['offset']) : 0;

  // Construimos WHERE dinámico (sin reutilizar el mismo placeholder dos veces)
  $where = "WHERE u.cooperativa_id = :coop";
  $params = [':coop' => $coop_id];

  if ($apicultor_id > 0) {
    $where .= " AND c.apicultor_id = :aid";
    $params[':aid'] = $apicultor_id;
  }

  // LIMIT/OFFSET deben ir como literales en MySQL con emulación desactivada
  $limitSql  = (string)$limit;
  $offsetSql = (string)$offset;

  $sql = "
    SELECT
      c.id,
      c.texto_comentario,
      c.calificacion,
      c.fecha,
      c.codigo,
      c.lote_id,
      c.apicultor_id,
      COALESCE(u.nombre, u.email) AS apicultor_nombre,
      u.email AS apicultor_email
    FROM comentarios c
    JOIN usuarios u ON u.id = c.apicultor_id
    $where
    ORDER BY c.fecha DESC, c.id DESC
    LIMIT $limitSql OFFSET $offsetSql
  ";

  $st = $db->prepare($sql);
  foreach ($params as $k => $v) {
    $st->bindValue($k, $v, PDO::PARAM_INT);
  }
  $st->execute();
  $rows = $st->fetchAll(PDO::FETCH_ASSOC);

  // Selector de apicultores de ESTA cooperativa
  $st2 = $db->prepare("
    SELECT id, COALESCE(nombre, email) AS nombre
    FROM usuarios
    WHERE cooperativa_id = :coop AND rol = 'apicultor'
    ORDER BY nombre ASC, id ASC
  ");
  $st2->execute([':coop' => $coop_id]);
  $apicultores = $st2->fetchAll(PDO::FETCH_ASSOC);

  echo json_encode(['ok'=>true, 'rows'=>$rows, 'apicultores'=>$apicultores], JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {
  http_response_code(500);
  echo json_encode(['ok'=>false,'error'=>'Servidor','detail'=>$e->getMessage()], JSON_UNESCAPED_UNICODE);
}
