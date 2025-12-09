<?php
// backend/helpers_mail.php
declare(strict_types=1);

/**
 * Capa delgada sobre mailer.php (PHPMailer).
 * - No redefine send_mail() si ya está cargado desde mailer.php.
 * - Expone send_mail_bool() para compatibilidad (retorna bool).
 * - El parámetro $replyTo es opcional; el FROM real siempre será EMAIL_FROM
 *   verificado en SendGrid (no uses remitentes no verificados).
 */

require_once __DIR__ . '/mailer.php'; // define send_mail($to, $subject, $html, $alt=null, $opts=[])

if (!function_exists('send_mail_bool')) {
  /**
   * Versión simple que retorna bool (compatibilidad con código legacy).
   * @param string       $to       destinatario
   * @param string       $subject  asunto
   * @param string       $html     cuerpo HTML
   * @param string|null  $replyTo  (opcional) se usará como Reply-To, NO cambia el From
   */
  function send_mail_bool(string $to, string $subject, string $html, ?string $replyTo = null): bool {
    $opts = [];
    if ($replyTo) {
      $opts['reply_to'] = $replyTo; // evita cambiar el From (SendGrid exige From verificado)
    }
    $res = send_mail($to, $subject, $html, null, $opts);
    return !empty($res['ok']);
  }
}

/* ===== Notas de uso =====
 * - Preferir siempre send_mail(...) de mailer.php para obtener el mensaje de error.
 * - Usa send_mail_bool(...) solo si tu código anterior esperaba un booleano.
 * - Asegúrate de tener en boot.php:
 *     EMAIL_FROM (remitente verificado), EMAIL_FROM_NAME,
 *     SMTP_HOST=smtp.sendgrid.net, SMTP_PORT=587, SMTP_SECURE=tls,
 *     SMTP_USER=apikey, SMTP_PASS=<tu API key>
 * - No agregues cabeceras 'X-SMTPAPI' en ninguna parte.
 */
