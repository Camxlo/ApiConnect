<?php
// backend/listar_comentarios.php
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
  if (defined('PDO::ATTR_EMULATE_PREPARES')) $db->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);

  // Parámetros
  $limit   = isset($_GET['limit'])  ? max(1, min(200, (int)$_GET['limit'])) : 50;
  $offset  = isset($_GET['offset']) ? max(0, (int)$_GET['offset']) : 0;
  $mine    = isset($_GET['mine']) ? (int)$_GET['mine'] : 0;              // solo del apicultor logueado
  $codigo  = trim((string)($_GET['codigo'] ?? ''));                       // filtrar por código de lote exacto
  $q       = trim((string)($_GET['q'] ?? ''));                            // búsqueda por código (contiene)

  // Usuario (puede ayudar a filtrar)
  $user = null;
  try { $user = require_login(); } catch (Throwable $e) { /* público -> sin filtros por usuario */ }

  // Armado de WHERE dinámico
  $where = [];
  $params = [];

  if ($codigo !== '') {
    $where[] = 'c.codigo = :codigo';
    $params[':codigo'] = $codigo;
  }
  if ($q !== '') {
    $where[] = 'c.codigo LIKE :q';
    $params[':q'] = '%'.$q.'%';
  }

  // mine=1 -> sólo comentarios cuyo apicultor_id sea el del usuario
  if ($mine && $user) {
    $where[] = 'c.apicultor_id = :mine_uid';
    $params[':mine_uid'] = (int)$user['id'];
  }

  // Si el logueado es cooperativa, limitar a comentarios de sus apicultores
  if ($user && isset($user['rol']) && strtolower((string)$user['rol']) === 'cooperativa') {
    // Sólo si hay cooperativa_id en usuarios
    $where[] = 'u.cooperativa_id = :coop_id';
    $params[':coop_id'] = (int)($user['cooperativa_id'] ?? 0);
  }

  $whereSql = $where ? ('WHERE '.implode(' AND ', $where)) : '';

  // NOTA: quitamos u.name (no existe). Usamos COALESCE(u.nombre, u.email)
  $sql = "
    SELECT
      c.id,
      c.texto_comentario,
      c.calificacion,
      c.fecha,
      c.codigo,
      c.lote_id,
      c.apicultor_id,
      COALESCE(u.nombre, u.email) AS apicultor_nombre
    FROM comentarios c
    LEFT JOIN usuarios u ON u.id = c.apicultor_id
    $whereSql
    ORDER BY c.fecha DESC, c.id DESC
    LIMIT :limit OFFSET :offset
  ";

  $st = $db->prepare($sql);
  foreach ($params as $k=>$v) {
    // enteros o strings
    if (is_int($v)) $st->bindValue($k, $v, PDO::PARAM_INT);
    else            $st->bindValue($k, $v, PDO::PARAM_STR);
  }
  $st->bindValue(':limit',  $limit,  PDO::PARAM_INT);
  $st->bindValue(':offset', $offset, PDO::PARAM_INT);
  $st->execute();

  $rows = $st->fetchAll(PDO::FETCH_ASSOC);

  echo json_encode(['ok'=>true, 'rows'=>$rows], JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {
  http_response_code(500);
  echo json_encode(['ok'=>false, 'error'=>'Servidor', 'detail'=>$e->getMessage()], JSON_UNESCAPED_UNICODE);
}
