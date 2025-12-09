<?php
// backend/whatsapp.php
declare(strict_types=1);

/**
 * Este archivo sirve de LIBRERÍA (define funciones wapp_* reutilizables)
 * y también como ENDPOINT (si se invoca directamente por HTTP).
 *
 * Funciones expuestas:
 *   - wapp_send_text(string $to, string $text, bool $respectCooldown = true): array
 *   - wapp_send_template(string $to, string $template, array $params = [], string $lang = 'es'): array
 *
 * Endpoint (POST/GET/JSON):
 *   to|phone=+57XXXXXXXXXX
 *   text|message="contenido"
 */

// ===================== CONFIG =====================
if (!defined('WPP_PROVIDER'))          define('WPP_PROVIDER', 'callmebot'); // 'callmebot' | 'cloud'
if (!defined('CALLMEBOT_APIKEY'))      define('CALLMEBOT_APIKEY', '8876765');
if (!defined('SEND_COOLDOWN_SECONDS')) define('SEND_COOLDOWN_SECONDS', 60);

// Cloud API (Meta) — solo si decides usarla
if (!defined('WPP_CLOUD_TOKEN'))       define('WPP_CLOUD_TOKEN', 'EAAC...');           // token
if (!defined('WPP_PHONE_NUMBER_ID'))   define('WPP_PHONE_NUMBER_ID', '123456789012345'); // phone_number_id

// ===================== UTILS ======================
function wapp_ensure_dir(string $dir): void {
  if (!is_dir($dir)) @mkdir($dir, 0775, true);
}
function wapp_log(string $msg): void {
  $file = __DIR__ . '/logs/wpp.log';
  wapp_ensure_dir(dirname($file));
  @file_put_contents($file, '['.date('Y-m-d H:i:s')."] $msg\n", FILE_APPEND);
}
function wapp_normalize_phone(string $p): string {
  // Mantén dígitos y +, corrige formatos típicos. 10 dígitos => +57XXXXXXXXXX (CO por defecto)
  $p = trim($p);
  $p = preg_replace('/[^\d+]/', '', $p) ?? '';
  if ($p === '') return '';
  if ($p[0] !== '+') {
    if (preg_match('/^57\d{10}$/', $p)) return '+'.$p;    // 57 + 10 dígitos
    if (preg_match('/^\d{10}$/', $p))   return '+57'.$p;  // asume Colombia
  }
  return $p;
}
function wapp_read_input(): array {
  $raw = file_get_contents('php://input') ?: '';
  $in  = json_decode($raw, true);
  if (!is_array($in)) $in = array_merge($_GET ?? [], $_POST ?? []);
  return $in;
}
function wapp_cooldown_path(string $phone): string {
  $safe = preg_replace('/\D+/', '', $phone) ?? 'unknown';
  $file = __DIR__ . "/logs/last_send_{$safe}.txt";
  wapp_ensure_dir(dirname($file));
  return $file;
}
function wapp_check_cooldown(string $phone): ?int {
  if (SEND_COOLDOWN_SECONDS <= 0) return null;
  $path = wapp_cooldown_path($phone);
  if (!is_file($path)) return null;
  $last = (int)trim((string)@file_get_contents($path));
  $elapsed = time() - $last;
  $left = SEND_COOLDOWN_SECONDS - $elapsed;
  return ($left > 0) ? $left : null;
}
function wapp_mark_sent(string $phone): void {
  @file_put_contents(wapp_cooldown_path($phone), (string)time());
}

// ================== SENDER: TEXT ==================
function wapp_send_text(string $to, string $text, bool $respectCooldown = true): array {
  $to = wapp_normalize_phone($to);
  $text = trim($text);

  if ($to === '' || $text === '') {
    return ['ok'=>false, 'error'=>'to/text requeridos'];
  }

  if ($respectCooldown && ($left = wapp_check_cooldown($to)) !== null) {
    return ['ok'=>false, 'error'=>"Demasiados intentos. Intenta de nuevo en {$left}s", 'rate_limit'=>$left];
  }

  try {
    if (WPP_PROVIDER === 'cloud') {
      if (WPP_CLOUD_TOKEN === 'EAAC...' || WPP_PHONE_NUMBER_ID === '123456789012345') {
        return ['ok'=>false, 'error'=>'Configura WPP_CLOUD_TOKEN y WPP_PHONE_NUMBER_ID para usar cloud.'];
      }

      $url = "https://graph.facebook.com/v20.0/".WPP_PHONE_NUMBER_ID."/messages";
      $payload = [
        'messaging_product' => 'whatsapp',
        'to'   => ltrim($to, '+'),
        'type' => 'text',
        'text' => ['preview_url'=>false, 'body' => $text],
      ];

      $ch = curl_init($url);
      curl_setopt_array($ch, [
        CURLOPT_HTTPHEADER     => [
          'Content-Type: application/json',
          'Authorization: Bearer '.WPP_CLOUD_TOKEN
        ],
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_UNICODE),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 30,
      ]);
      $res  = curl_exec($ch);
      $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
      $err  = curl_error($ch);
      curl_close($ch);

      wapp_log("CLOUD TEXT -> to={$to} http={$http} err={$err} res={$res}");

      if ($err)  return ['ok'=>false, 'error'=>"cURL: $err"];
      if ($http < 200 || $http >= 300) return ['ok'=>false, 'error'=>"HTTP $http", 'raw'=>$res];

      wapp_mark_sent($to);
      return ['ok'=>true, 'provider'=>'cloud', 'http'=>$http, 'raw'=>json_decode((string)$res,true)];

    } else {
      // ===== CallMeBot =====
      if (CALLMEBOT_APIKEY === '' || CALLMEBOT_APIKEY === '000000') {
        return ['ok'=>false, 'error'=>'Configura CALLMEBOT_APIKEY'];
      }

      $num  = ltrim($to, '+'); // sin '+'
      $msg  = urlencode($text);
      $url  = "https://api.callmebot.com/whatsapp.php?phone={$num}&text={$msg}&apikey=".urlencode(CALLMEBOT_APIKEY);

      $ch = curl_init($url);
      curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 30,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_USERAGENT      => 'ApiConnect/1.0',
      ]);
      $res  = curl_exec($ch);
      $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
      $err  = curl_error($ch);
      curl_close($ch);

      wapp_log("CALLMEBOT -> to={$to} http={$http} err={$err} res={$res}");

      if ($err)  return ['ok'=>false, 'error'=>"cURL: $err"];
      if ($http < 200 || $http >= 300) return ['ok'=>false, 'error'=>"HTTP $http", 'raw'=>$res];

      $body = (string)$res;
      $ok = stripos($body, 'Message queued') !== false || stripos($body, 'Message sent') !== false;

      if ($ok) {
        wapp_mark_sent($to);
        return ['ok'=>true, 'provider'=>'callmebot', 'http'=>$http, 'raw'=>$body];
      }
      // Respuesta inesperada pero 200: devuélvela para depurar
      return ['ok'=>false, 'provider'=>'callmebot', 'http'=>$http, 'error'=>'Respuesta inesperada', 'raw'=>$body];
    }
  } catch (Throwable $e) {
    wapp_log("ERROR -> ".$e->getMessage());
    return ['ok'=>false, 'error'=>$e->getMessage()];
  }
}

// ======= SENDER: TEMPLATE (solo Cloud, opcional) =======
function wapp_send_template(string $to, string $template, array $params = [], string $lang = 'es'): array {
  $to = wapp_normalize_phone($to);
  if ($to === '' || $template === '') {
    return ['ok'=>false, 'error'=>'to/template requeridos'];
  }
  if (WPP_PROVIDER !== 'cloud') {
    return ['ok'=>false, 'error'=>'Templates solo disponibles con WPP_PROVIDER=cloud'];
  }
  if (WPP_CLOUD_TOKEN === 'EAAC...' || WPP_PHONE_NUMBER_ID === '123456789012345') {
    return ['ok'=>false, 'error'=>'Configura WPP_CLOUD_TOKEN y WPP_PHONE_NUMBER_ID'];
  }

  $components = [];
  if (!empty($params)) {
    $components[] = [
      'type' => 'body',
      'parameters' => array_map(fn($p)=>['type'=>'text','text'=>"$p"], $params),
    ];
  }

  try {
    $url = "https://graph.facebook.com/v20.0/".WPP_PHONE_NUMBER_ID."/messages";
    $payload = [
      'messaging_product' => 'whatsapp',
      'to'       => ltrim($to, '+'),
      'type'     => 'template',
      'template' => [
        'name'     => $template,
        'language' => ['code' => $lang],
        'components'=> $components
      ]
    ];

    $ch = curl_init($url);
    curl_setopt_array($ch, [
      CURLOPT_HTTPHEADER     => [
        'Content-Type: application/json',
        'Authorization: Bearer '.WPP_CLOUD_TOKEN
      ],
      CURLOPT_POST           => true,
      CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_UNICODE),
      CURLOPT_RETURNTRANSFER => true,
      CURLOPT_TIMEOUT        => 30,
    ]);
    $res  = curl_exec($ch);
    $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err  = curl_error($ch);
    curl_close($ch);

    wapp_log("CLOUD TPL -> to={$to} tpl={$template} http={$http} err={$err} res={$res}");

    if ($err)  return ['ok'=>false, 'error'=>"cURL: $err"];
    if ($http < 200 || $http >= 300) return ['ok'=>false, 'error'=>"HTTP $http", 'raw'=>$res];

    // Opcional: cooldown también para cloud
    wapp_mark_sent($to);
    return ['ok'=>true, 'provider'=>'cloud', 'http'=>$http, 'raw'=>json_decode((string)$res,true)];
  } catch (Throwable $e) {
    wapp_log("ERROR -> ".$e->getMessage());
    return ['ok'=>false, 'error'=>$e->getMessage()];
  }
}

// ============== ENDPOINT HTTP opcional ==============
$is_http_entry = (php_sapi_name() !== 'cli') && (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__);
if ($is_http_entry) {
  if (!headers_sent()) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
  }
  $in   = wapp_read_input();
  $to   = (string)($in['to'] ?? $in['phone'] ?? '');
  $text = (string)($in['text'] ?? $in['message'] ?? '');
  $respect = !isset($in['respect_cooldown']) || !in_array(strtolower((string)$in['respect_cooldown']), ['0','false','no'], true);

  $out = wapp_send_text($to, $text, $respect);
  http_response_code(!empty($out['ok']) ? 200 : (isset($out['rate_limit']) ? 429 : 400));
  echo json_encode($out, JSON_UNESCAPED_UNICODE);
  exit;
}
