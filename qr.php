<?php
// Redirector de compatibilidad para QR antiguos
require __DIR__ . '/backend/boot.php';

function base_url(){
  $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
  $host  = $_SERVER['HTTP_HOST'] ?? 'localhost';
  return ($https ? 'https' : 'http').'://'.$host;
}

$tipo = $_GET['tipo'] ?? '';
$id   = (int)($_GET['id'] ?? 0);

if ($tipo !== 'lote' || $id <= 0) {
  http_response_code(400); echo "Parámetros inválidos"; exit;
}

try {
  $st = $db->prepare("SELECT codigo FROM lotes WHERE id=? LIMIT 1");
  $st->execute([$id]);
  $codigo = $st->fetchColumn();
  if (!$codigo) { http_response_code(404); echo "Lote no encontrado"; exit; }

  header("Location: " . base_url()."/apimonitor/lote.html?codigo=".rawurlencode($codigo), true, 302);
  exit;
} catch (Throwable $e) {
  http_response_code(500); echo "Error del servidor";
}
