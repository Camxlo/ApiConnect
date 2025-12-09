<?php
// backend/mailer.php
declare(strict_types=1);

/**
 * Envío de correo con PHPMailer (SMTP o mail() como fallback).
 * Requiere que boot.php defina EMAIL_FROM/EMAIL_FROM_NAME y SMTP_*.
 * NO agrega cabeceras X-SMTPAPI (evita "Invalid SMTPAPI header" en SendGrid).
 */

require_once __DIR__ . '/boot.php';
require_once __DIR__ . '/../vendor/autoload.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

/* ===== Helpers de configuración (fallbacks por si no vienen de boot.php) ===== */
if (!function_exists('mailer_env')) {
  function mailer_env(string $k, $default = null) {
    $v = getenv($k);
    return ($v === false || $v === null) ? $default : $v;
  }
}

if (!defined('MAIL_TRANSPORT'))  define('MAIL_TRANSPORT',  (string) mailer_env('MAIL_TRANSPORT', 'smtp')); // smtp | mail
if (!defined('EMAIL_FROM'))      define('EMAIL_FROM',      (string) (defined('EMAIL_FROM') ? EMAIL_FROM : mailer_env('EMAIL_FROM', 'no-reply@localhost')));
if (!defined('EMAIL_FROM_NAME')) define('EMAIL_FROM_NAME', (string) (defined('EMAIL_FROM_NAME') ? EMAIL_FROM_NAME : mailer_env('EMAIL_FROM_NAME', 'Api Connect')));
if (!defined('SMTP_HOST'))       define('SMTP_HOST',       (string) mailer_env('SMTP_HOST', 'smtp.sendgrid.net'));
if (!defined('SMTP_PORT'))       define('SMTP_PORT',       (int)    mailer_env('SMTP_PORT', 587));
if (!defined('SMTP_USER'))       define('SMTP_USER',       (string) mailer_env('SMTP_USER', ''));
if (!defined('SMTP_PASS'))       define('SMTP_PASS',       (string) mailer_env('SMTP_PASS', ''));
if (!defined('SMTP_SECURE'))     define('SMTP_SECURE',     strtolower((string) mailer_env('SMTP_SECURE', 'tls'))); // tls | ssl | (vacío)
if (!defined('SMTP_TIMEOUT'))    define('SMTP_TIMEOUT',    (int)    mailer_env('SMTP_TIMEOUT', 20));

/** Log opcional a backend/logs/mail.log */
function mailer_log(string $msg): void {
  $f = __DIR__ . '/logs/mail.log';
  if (!is_dir(dirname($f))) @mkdir(dirname($f), 0775, true);
  @file_put_contents($f, '['.date('Y-m-d H:i:s')."] $msg\n", FILE_APPEND);
}
// === Enviar con Dynamic Template de SendGrid (API v3) ===
function send_mail_sg_template($to, string $templateId, array $data): array {
  $apiKey = defined('SENDGRID_API_KEY') && SENDGRID_API_KEY !== '' ? SENDGRID_API_KEY : (defined('SMTP_PASS') ? SMTP_PASS : '');
  if ($apiKey === '') return ['ok'=>false,'error'=>'SENDGRID_API_KEY vacío'];

  $toArr = [];
  if (is_array($to)) {
    foreach ($to as $addr) if (is_string($addr) && $addr !== '') $toArr[] = ['email' => $addr];
  } else {
    $toArr[] = ['email' => (string)$to];
  }

  $payload = [
    'from' => ['email' => EMAIL_FROM, 'name' => (defined('EMAIL_FROM_NAME')? EMAIL_FROM_NAME : 'Api Connect')],
    'personalizations' => [[
      'to' => $toArr,
      'dynamic_template_data' => $data,
    ]],
    'template_id' => $templateId,
  ];

  $ch = curl_init('https://api.sendgrid.com/v3/mail/send');
  curl_setopt_array($ch, [
    CURLOPT_HTTPHEADER => [
      'Authorization: Bearer ' . $apiKey,
      'Content-Type: application/json'
    ],
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT => 30,
  ]);
  $res  = curl_exec($ch);
  $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
  $err  = curl_error($ch);
  curl_close($ch);

  if ($err)            return ['ok'=>false, 'error'=>"cURL: $err", 'http'=>$http?:0, 'raw'=>$res];
  if ($http < 200 || $http >= 300) return ['ok'=>false, 'error'=>"HTTP $http", 'http'=>$http, 'raw'=>$res];
  return ['ok'=>true, 'http'=>$http];
}

/**
 * Envía un correo.
 *
 * @param string|array $to   Uno o varios correos (array).
 * @param string       $subject
 * @param string       $html  Cuerpo HTML
 * @param string|null  $alt   Texto alterno; si es null se genera a partir del HTML.
 * @param array        $opts  Opcionales: ['reply_to' => 'correo@dominio', 'list_unsubscribe' => 'mailto:bajas@...']
 *
 * @return array { ok: bool, error?: string }
 */
function send_mail($to, string $subject, string $html, ?string $alt = null, array $opts = []): array {
  $mail = new PHPMailer(true);

  try {
    $mail->CharSet   = 'UTF-8';
    $mail->Timeout   = (int) SMTP_TIMEOUT;
    $mail->XMailer   = 'ApiConnect PHPMailer';
    $mail->isHTML(true);

    // ===== Transporte =====
    $useSmtp = (MAIL_TRANSPORT === 'smtp');
    if ($useSmtp) {
      $mail->isSMTP();
      $mail->Host       = SMTP_HOST;
      $mail->Port       = (int) SMTP_PORT;

      // Seguridad
      $sec = strtolower((string) SMTP_SECURE);
      if ($sec === 'ssl') {
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;      // SMTPS (465)
      } elseif ($sec === 'tls' || $sec === 'starttls' || $sec === '') {
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;   // STARTTLS (587)
      }

      // Auth
      if (SMTP_USER !== '' || SMTP_PASS !== '') {
        $mail->SMTPAuth   = true;
        $mail->Username   = SMTP_USER; // en SendGrid: 'apikey'
        $mail->Password   = SMTP_PASS; // en SendGrid: API Key
      }
    } else {
      $mail->isMail(); // Fallback al binario del sistema
    }

    // ===== Remitente =====
    $fromName = defined('EMAIL_FROM_NAME') ? EMAIL_FROM_NAME : 'Api Connect';
    $mail->setFrom(EMAIL_FROM, $fromName);

    // Reply-To opcional
    if (!empty($opts['reply_to'])) {
      $mail->addReplyTo((string)$opts['reply_to']);
    }

    // Destinatarios
    if (is_array($to)) {
      foreach ($to as $addr) if (is_string($addr) && $addr !== '') $mail->addAddress($addr);
    } else {
      $mail->addAddress((string)$to);
    }

    // ===== Contenido =====
    $mail->Subject = $subject;
    if ($alt === null) {
      // Generar un alt text simple desde el HTML
      $plain = strip_tags(str_replace(["<br>", "<br/>", "<br />"], "\n", $html));
      $plain = html_entity_decode($plain, ENT_QUOTES | ENT_HTML5, 'UTF-8');
      $plain = preg_replace('/[ \t]+/', ' ', $plain);
      $plain = preg_replace('/\n{3,}/', "\n\n", trim((string)$plain));
      $alt   = $plain !== '' ? $plain : ' ';
    }
    $mail->Body    = $html;
    $mail->AltBody = $alt;

    // Headers seguros extra (opcionales)
    if (!empty($opts['list_unsubscribe'])) {
      // Ej: mailto:bajas@tudominio?subject=unsubscribe
      $mail->addCustomHeader('List-Unsubscribe', '<' . $opts['list_unsubscribe'] . '>');
    }
    $mail->addCustomHeader('X-Origin-App', 'ApiConnect');

    // MUY IMPORTANTE: NUNCA agregues 'X-SMTPAPI' ni 'SMTPAPI'
    // $mail->addCustomHeader('X-SMTPAPI', ...);  // ❌ PROHIBIDO

    // Enviar
    $ok = $mail->send();

    return $ok ? ['ok' => true] : ['ok' => false, 'error' => $mail->ErrorInfo];

  } catch (Exception $e) {
    mailer_log('PHPMailer EXC: ' . $e->getMessage());
    return ['ok' => false, 'error' => $e->getMessage()];
  }
}
