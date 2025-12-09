<?php
// backend/verificar_wpp.php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');

session_start();

$raw = file_get_contents('php://input');
$in  = json_decode($raw, true);
if (!is_array($in)) $in = $_POST;

$code  = trim((string)($in['codigo'] ?? $in['code'] ?? ''));
$email = trim((string)($in['email'] ?? ''));
$phone = trim((string)($in['telefono'] ?? $in['phone'] ?? ''));

if ($code === '' || !preg_match('/^\d{6}$/', $code)) {
  http_response_code(422);
  echo json_encode(['ok'=>false,'error'=>'codigo inválido']);
  exit;
}

$otp = $_SESSION['wpp_otp'] ?? null;
if (!is_array($otp)) {
  http_response_code(409);
  echo json_encode(['ok'=>false,'error'=>'No hay verificación activa. Reenvía el código.']);
  exit;
}

if ($email !== '' && strcasecmp($email, (string)$otp['email']) !== 0) {
  http_response_code(409);
  echo json_encode(['ok'=>false,'error'=>'El email no coincide con la solicitud enviada']);
  exit;
}
if ($phone !== '' && $phone !== $otp['phone']) {
  http_response_code(409);
  echo json_encode(['ok'=>false,'error'=>'El teléfono no coincide con la solicitud enviada']);
  exit;
}

$now = time();
if ($now > (int)$otp['expires']) {
  unset($_SESSION['wpp_otp']);
  http_response_code(410);
  echo json_encode(['ok'=>false,'error'=>'Código expirado. Solicita uno nuevo.']);
  exit;
}

$attempts = (int)$otp['attempts'];
if ($attempts >= 5) {
  unset($_SESSION['wpp_otp']);
  http_response_code(429);
  echo json_encode(['ok'=>false,'error'=>'Demasiados intentos. Pide un nuevo código.']);
  exit;
}

// verifica hash
$_SESSION['wpp_otp']['attempts'] = $attempts + 1;
if (!password_verify($code, (string)$otp['hash'])) {
  http_response_code(401);
  echo json_encode(['ok'=>false,'error'=>'Código incorrecto']);
  exit;
}

// ¡Listo!
$_SESSION['wpp_otp']['verified']  = true;
$_SESSION['wpp_verified_phone']   = $otp['phone'];
$_SESSION['wpp_verified_email']   = $otp['email'];

echo json_encode(['ok'=>true,'message'=>'Verificado','phone'=>$otp['phone']]);
