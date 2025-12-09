<?php
header('Content-Type: application/json; charset=utf-8');
require __DIR__ . '/boot.php';

// phpqrcode (ruta relativa a /apimonitor/)
require_once dirname(__DIR__) . '/lib/phpqrcode/qrlib.php';

$resp = function($arr, $code=200){
  http_response_code($code);
  echo json_encode($arr, JSON_UNESCAPED_UNICODE);
  exit;
};

// base URL (http/https + host)
function base_url(){
  $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
  $host  = $_SERVER['HTTP_HOST'] ?? 'localhost';
  return ($https ? 'https' : 'http').'://'.$host;
}

try {
  $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
  if (defined('PDO::ATTR_EMULATE_PREPARES')) $db->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);

  $codigo = trim($_GET['codigo'] ?? '');
  $tipo   = trim($_GET['tipo']   ?? '');
  $id     = (int)($_GET['id']    ?? 0);

  // Si nos pasan un código, resolvemos a lote y obtenemos id
  if ($codigo !== '') {
    $st = $db->prepare("SELECT id FROM lotes WHERE codigo = :codigo LIMIT 1");
    $st->execute([':codigo'=>$codigo]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    if (!$row) $resp(['ok'=>false,'error'=>'Lote no encontrado'], 404);
    $tipo = 'lote';
    $id   = (int)$row['id'];
  }

  if ($tipo === '' || $id <= 0) {
    $resp(['ok'=>false,'error'=>'Faltan parámetros (codigo o tipo/id)'], 400);
  }

  // Target del QR:
  // Para 'lote' intentamos siempre llevar a lote.html?codigo=... (página pública)
  $target = null;
  if ($tipo === 'lote') {
    // Si no venía codigo, lo buscamos por id
    if ($codigo === '') {
      $st = $db->prepare("SELECT codigo FROM lotes WHERE id = :id LIMIT 1");
      $st->execute([':id'=>$id]);
      $codigo = (string)($st->fetchColumn() ?: '');
      if ($codigo === '') {
        $resp(['ok'=>false,'error'=>'Lote no encontrado'], 404);
      }
    }
    $target = base_url()."/apimonitor/lote.html?codigo=".rawurlencode($codigo);
  } else {
    // genérico (usa tu handler QR si deseas otros tipos)
    $target = base_url()."/apimonitor/qr.php?tipo=".rawurlencode($tipo)."&id=".$id;
  }

  // Archivo PNG destino
  $dir  = dirname(__DIR__).'/qrs';
  if (!is_dir($dir)) @mkdir($dir, 0775, true);
  $safeCode = $codigo !== '' ? $codigo : ($tipo.'_'.$id);
  $safeCode = preg_replace('/[^A-Za-z0-9_\-]/','_', $safeCode);
  $file = $dir . '/QR_' . $safeCode . '.png';

  // Generar QR (ECLEVEL_M, tamaño 6 como tenías)
  QRcode::png($target, $file, QR_ECLEVEL_M, 6);

  // URL pública del PNG
  $pngUrl = "/apimonitor/qrs/".basename($file);

  $resp(['ok'=>true, 'pngUrl'=>$pngUrl, 'target'=>$target, 'tipo'=>$tipo, 'id'=>$id, 'codigo'=>$codigo ?: null]);
} catch (Throwable $e) {
  $resp(['ok'=>false, 'error'=>'Servidor', 'detail'=>$e->getMessage()], 500);
}
