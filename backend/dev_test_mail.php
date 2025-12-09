<?php
declare(strict_types=1);

require __DIR__ . '/boot.php';
require __DIR__ . '/../vendor/autoload.php';

use PHPMailer\PHPMailer\PHPMailer;

$to = $_GET['to'] ?? '';
if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
  http_response_code(422);
  echo json_encode(['ok'=>false,'error'=>'Usa ?to=correo@ejemplo.com']); exit;
}

$mail = new PHPMailer(true);
$mail->isSMTP();
$mail->Host       = SMTP_HOST;
$mail->Port       = SMTP_PORT;
$mail->SMTPAuth   = true;
$mail->SMTPSecure = SMTP_SECURE ?: PHPMailer::ENCRYPTION_STARTTLS;
$mail->Username   = SMTP_USER;            // 'apikey' en SendGrid
$mail->Password   = SMTP_PASS;            // tu API key
$mail->CharSet    = 'UTF-8';
$mail->isHTML(true);

// IMPORTANTE: el From debe ser tu Single Sender verificado
$mail->setFrom(EMAIL_FROM, EMAIL_FROM_NAME);
$mail->addAddress($to);

$mail->Subject = '✅ Prueba SMTP Api Connect (SendGrid)';
$mail->Body    = '<p>Hola, envío de prueba desde XAMPP vía SendGrid SMTP.</p>';
$mail->AltBody = 'Hola, envío de prueba desde XAMPP vía SendGrid SMTP.';

// Opcional: ver handshake SMTP
// $mail->SMTPDebug = 2;

echo $mail->send()
  ? json_encode(['ok'=>true, 'msg'=>'Enviado'])
  : json_encode(['ok'=>false, 'error'=>$mail->ErrorInfo]);
