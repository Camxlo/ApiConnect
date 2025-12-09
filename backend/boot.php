<?php
// backend/boot.php
declare(strict_types=1);

if (!headers_sent()) {
  header('Content-Type: application/json; charset=utf-8');
}

/* ============= Ruta del proyecto ============= */
$ROOT = dirname(__DIR__);

/* ============= Helpers ============= */
if (!function_exists('env')) {
  function env(string $k, $default = null) {
    $v = getenv($k);
    return ($v === false || $v === null || $v === '') ? $default : $v;
  }
}
if (!function_exists('ends_with')) {
  function ends_with(string $haystack, string $needle): bool {
    $n = strlen($needle);
    if ($n === 0) return true;
    return substr($haystack, -$n) === $needle;
  }
}

/* ============= Config DB por defecto (override por db_config.php / config.php / env) ============= */
$dbHost = env('DB_HOST', '127.0.0.1');
$dbPort = (string)env('DB_PORT', '3306');
$dbName = env('DB_NAME', 'apimonitor');
$dbUser = env('DB_USER', 'root');
$dbPass = env('DB_PASS', '');

/* Archivos opcionales */
$cfgA = $ROOT . '/db_config.php';
$cfgB = $ROOT . '/config.php';
if (is_file($cfgA)) {
  require_once $cfgA;
  if (isset($servername)) $dbHost = $servername;
  if (isset($dbname))     $dbName = $dbname;
  if (isset($username))   $dbUser = $username;
  if (isset($password))   $dbPass = $password;
  if (isset($dbport))     $dbPort = (string)$dbport;
}
if (is_file($cfgB)) {
  require_once $cfgB;
  if (defined('DB_HOST')) $dbHost = DB_HOST;
  if (defined('DB_PORT')) $dbPort = (string)DB_PORT;
  if (defined('DB_NAME')) $dbName = DB_NAME;
  if (defined('DB_USER')) $dbUser = DB_USER;
  if (defined('DB_PASS')) $dbPass = DB_PASS;
}

/* ============= Conexión PDO principal ============= */
$dsn = "mysql:host={$dbHost};port={$dbPort};dbname={$dbName};charset=utf8mb4";
$options = [
  PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
  PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
  PDO::ATTR_EMULATE_PREPARES   => false,
];
try {
  $db = new PDO($dsn, $dbUser, $dbPass, $options);
} catch (Throwable $e) {
  http_response_code(500);
  echo json_encode(['ok'=>false, 'error'=>'DB', 'detail'=>$e->getMessage()], JSON_UNESCAPED_UNICODE);
  exit;
}

/* ============= Bridge mysqli (compat) ============= */
if (!isset($mysqli)) {
  mysqli_report(MYSQLI_REPORT_OFF);
  $mysqli = @new mysqli($dbHost, $dbUser, $dbPass, $dbName, (int)$dbPort);
  if ($mysqli && !$mysqli->connect_errno) {
    $mysqli->set_charset('utf8mb4');
  } else {
    $mysqli = null;
  }
}

/* ============= Sesión (path automático) ============= */
if (session_status() !== PHP_SESSION_ACTIVE) {
  $cookiePath = '/';
  if (!empty($_SERVER['SCRIPT_NAME'])) {
    $dir = rtrim(str_replace('\\','/', dirname($_SERVER['SCRIPT_NAME'])), '/');
    $cookiePath = $dir ?: '/';
  }
  session_set_cookie_params([
    'lifetime' => 0,
    'path'     => $cookiePath,
    'httponly' => true,
    'samesite' => 'Lax',
  ]);
  session_start();
}

/* ============= Helper auth ============= */
function require_login(): array {
  if (session_status() !== PHP_SESSION_ACTIVE) session_start();

  if (!empty($_SESSION['user']) && !empty($_SESSION['user']['id'])) {
    $u = $_SESSION['user'];
    if (!isset($u['role']) && isset($u['rol'])) $u['role'] = $u['rol'];

    if (!isset($u['cooperativa_id']) || !isset($u['rol'])) {
      $st = $GLOBALS['db']->prepare(
        "SELECT id, nombre, email, rol, cooperativa_id
         FROM usuarios WHERE id = :id LIMIT 1"
      );
      $st->execute([':id' => (int)$u['id']]);
      if ($row = $st->fetch(PDO::FETCH_ASSOC)) {
        $u = array_merge($u, $row);
        $u['role'] = $u['rol'];
        $_SESSION['user'] = $u;
      }
    }
    $u['cooperativa_id'] = (int)($u['cooperativa_id'] ?? 0);
    return $u;
  }

  if (!empty($_SESSION['user_id'])) {
    $uid = (int)$_SESSION['user_id'];
    $st = $GLOBALS['db']->prepare(
      "SELECT id, nombre, email, rol, cooperativa_id
       FROM usuarios WHERE id = :id LIMIT 1"
    );
    $st->execute([':id' => $uid]);
    if ($u = $st->fetch(PDO::FETCH_ASSOC)) {
      $u['role'] = $u['rol'];
      $u['cooperativa_id'] = (int)($u['cooperativa_id'] ?? 0);
      $_SESSION['user'] = $u;
      return $u;
    }
  }

  http_response_code(401);
  echo json_encode(['ok'=>false, 'error'=>'No autenticado'], JSON_UNESCAPED_UNICODE);
  exit;
}

/* ============= Zona horaria y rutas ============= */
date_default_timezone_set('America/Bogota');
if (!defined('APP_NAME')) define('APP_NAME', env('APP_NAME', 'Api Connect'));
if (!defined('LOG_DIR'))  define('LOG_DIR', $ROOT . '/backend/logs');
if (!is_dir(LOG_DIR)) @mkdir(LOG_DIR, 0775, true);

/* ============= Teléfonos / Alertas ============= */
if (!defined('DEFAULT_CC')) define('DEFAULT_CC', env('DEFAULT_CC', '+57'));
if (!defined('ALERTS_RATE_LIMIT_MIN')) define('ALERTS_RATE_LIMIT_MIN', (int)env('ALERTS_RATE_LIMIT_MIN', 30));
if (!defined('WAPP_RATE_LIMIT_MIN'))   define('WAPP_RATE_LIMIT_MIN', ALERTS_RATE_LIMIT_MIN);

/* ============= WhatsApp (opcional) ============= */
if (!defined('WAPP_ENABLED'))         define('WAPP_ENABLED', (bool)env('WAPP_ENABLED', true));
if (!defined('WAPP_PHONE_NUMBER_ID')) define('WAPP_PHONE_NUMBER_ID', env('WAPP_PHONE_NUMBER_ID', 'TU_PHONE_NUMBER_ID'));
if (!defined('WAPP_TOKEN'))           define('WAPP_TOKEN', env('WAPP_TOKEN', 'TU_ACCESS_TOKEN_LARGO'));
if (!defined('WPP_PROVIDER'))         define('WPP_PROVIDER', env('WPP_PROVIDER', 'callmebot'));
if (!defined('CALLMEBOT_APIKEY'))     define('CALLMEBOT_APIKEY', env('CALLMEBOT_APIKEY', '000000'));

/* ============= Correo (SMTP SendGrid) ============= */
if (!defined('MAIL_TRANSPORT')) define('MAIL_TRANSPORT', 'smtp');

// From = tu Single Sender verificado en SendGrid
if (!defined('EMAIL_FROM'))      define('EMAIL_FROM', 'soporteapiconnect@gmail.com');
if (!defined('EMAIL_FROM_NAME')) define('EMAIL_FROM_NAME', APP_NAME);

// Parámetros SMTP SendGrid
if (!defined('SMTP_HOST'))    define('SMTP_HOST', 'smtp.sendgrid.net');
if (!defined('SMTP_PORT'))    define('SMTP_PORT', 587);      // si 587 falla, prueba 465
if (!defined('SMTP_SECURE'))  define('SMTP_SECURE', 'tls');  // con 465 usa 'ssl'
if (!defined('SMTP_USER'))    define('SMTP_USER', 'apikey'); // literal en SendGrid

// *** IMPORTANTE: aquí ya NO va la clave real ***
if (!defined('SMTP_PASS'))    define('SMTP_PASS', env('SMTP_PASS', 'CHANGE_ME_SMTP_PASS'));
if (!defined('SMTP_TIMEOUT')) define('SMTP_TIMEOUT', 20);


