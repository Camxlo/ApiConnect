<?php
// backend/iniciar_verificacion_wpp.php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');

session_start();

// Si tienes helpers_phone.php con normalize_phone(), cárgalo. Si no, comentarlo.
$normalize = function(string $p): string {
  $p = trim($p);
  $p = preg_replace('/[^\d+]/', '', $p);
  if ($p === '') return '';
  if ($p[0] !== '+') {
    if (preg_match('/^57\d{10}$/', $p)) return '+'.$p;
    if (preg_match('/^\d{10}$/', $p)) return '+57'.$p; // por defecto CO
  }
  return $p;
};

// ------------ input ------------
$raw = file_get_contents('php://input');
$in  = json_decode($raw, true);
if (!is_array($in)) $in = $_POST;

$email = trim((string)($in['email'] ?? ''));
$phone = trim((string)($in['telefono'] ?? $in['phone'] ?? ''));

if ($email === '' || $phone === '') {
  http_response_code(422);
  echo json_encode(['ok'=>false,'error'=>'telefono y email requeridos']);
  exit;
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
  http_response_code(422);
  echo json_encode(['ok'=>false,'error'=>'email inválido']);
  exit;
}

$phone = $normalize($phone);
if ($phone === '') {
  http_response_code(422);
  echo json_encode(['ok'=>false,'error'=>'teléfono inválido']);
  exit;
}

// ------------ rate limit (60s) ------------
$now = time();
if (!empty($_SESSION['wpp_otp']) &&
    is_array($_SESSION['wpp_otp']) &&
    $_SESSION['wpp_otp']['phone'] === $phone &&
    isset($_SESSION['wpp_otp']['sent_at']) &&
    ($now - (int)$_SESSION['wpp_otp']['sent_at']) < 60) {
  $left = 60 - ($now - (int)$_SESSION['wpp_otp']['sent_at']);
  echo json_encode(['ok'=>false,'error'=>"Espera {$left}s para reenviar."]);
  exit;
}

// ------------ genera OTP y guarda en sesión ------------
$code = (string)random_int(100000, 999999);
$hash = password_hash($code, PASSWORD_BCRYPT);

$_SESSION['wpp_otp'] = [
  'email'    => $email,
  'phone'    => $phone,
  'hash'     => $hash,
  'sent_at'  => $now,
  'expires'  => $now + 600,   // 10 minutos
  'attempts' => 0,
  'verified' => false,
];

// ------------ envía por tu whatsapp.php ------------
$scheme = (!empty($_SERVER['REQUEST_SCHEME']) ? $_SERVER['REQUEST_SCHEME'] : 'http');
$host   = (!empty($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : 'localhost');
$base   = "{$scheme}://{$host}";
$url    = $base . '/apimonitor/backend/whatsapp.php';

$msg = "Tu código Api Connect es: {$code}. Válido por 10 minutos.";
$ch = curl_init($url);
curl_setopt_array($ch, [
  CURLOPT_POST           => true,
  CURLOPT_POSTFIELDS     => http_build_query(['to'=>$phone, 'text'=>$msg]),
  CURLOPT_RETURNTRANSFER => true,
  CURLOPT_TIMEOUT        => 20,
]);
$res  = curl_exec($ch);
$http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$err  = curl_error($ch);
curl_close($ch);

if ($err || $http < 200 || $http >= 300) {
  unset($_SESSION['wpp_otp']);
  http_response_code(500);
  echo json_encode(['ok'=>false,'error'=>'No se pudo enviar el código','detail'=>$err ?: $res]);
  exit;
}

echo json_encode(['ok'=>true, 'message'=>'Código enviado']);
