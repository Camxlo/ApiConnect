<?php
// backend/registro.php
declare(strict_types=1);

// Carga configuración unificada (DB, SMTP, WhatsApp, timezone, etc.)
require_once __DIR__ . '/boot.php';

// Mailer (usa las constantes definidas en boot.php)
require_once __DIR__ . '/mailer.php';

header('Content-Type: application/json; charset=utf-8');
if (session_status() !== PHP_SESSION_ACTIVE) session_start();

/* ===== URL de login a usar en los correos ===== */
$loginUrl = 'http://localhost/apimonitor/login.html';

/* -------- Polyfill para PHP < 8 (str_starts_with) -------- */
if (!function_exists('str_starts_with')) {
  function str_starts_with(string $haystack, string $needle): bool {
    return $needle === '' || strncmp($haystack, $needle, strlen($needle)) === 0;
  }
}

/* ---------------- Utils ---------------- */
function in_arr($a, ...$ks){ foreach($ks as $k){ if(isset($a[$k])) return $a[$k]; } return null; }
function fail(int $code, string $msg){
  http_response_code($code);
  echo json_encode(["ok"=>false,"error"=>$msg], JSON_UNESCAPED_UNICODE);
  exit;
}

/**
 * Normaliza número a E.164 básico.
 * Si son 10 dígitos, antepone CC por defecto (de boot.php: DEFAULT_CC).
 */
function normalize_msisdn(?string $raw, string $defaultCc = '+57'): ?string {
  $raw = trim((string)$raw);
  if ($raw === '') return null;

  $p = preg_replace('/[^\d+]/', '', $raw) ?? '';
  if ($p === '') return null;

  if ($p[0] === '+') {
    $digits = preg_replace('/\D+/', '', $p) ?? '';
    return $digits !== '' ? ('+' . $digits) : null;
  }

  $digits = preg_replace('/\D+/', '', $p) ?? '';
  if ($digits === '') return null;

  // Si ya trae el CC por defecto y longitud suficiente
  if (strlen($digits) >= 11 && str_starts_with($digits, ltrim($defaultCc, '+'))) {
    return '+' . $digits;
  }

  // Caso común CO: 10 dígitos -> +57XXXXXXXXXX (o el CC por defecto configurado)
  if (strlen($digits) === 10) return $defaultCc . $digits;

  return '+' . $digits;
}

/* -------- Plantilla bonita de correo -------- */
function email_bonito(string $titulo, string $parrafosHtml, string $loginUrl): string {
  // $parrafosHtml: bloque <p>/<ul>... personalizado para cada caso
  $loginUrlEsc = htmlspecialchars($loginUrl, ENT_QUOTES, 'UTF-8');
  return <<<HTML
<!doctype html>
<html lang="es">
  <head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{$titulo}</title>
    <link href="https://fonts.googleapis.com/css2?family=Work+Sans:wght@400;600;700&family=Noto+Sans:wght@400;500;700&display=swap" rel="stylesheet">
  </head>
  <body style="margin:0; padding:0; background-color:#fcfbf8; font-family:'Work Sans','Noto Sans',sans-serif; color:#1c180d;">
    <table role="presentation" cellpadding="0" cellspacing="0" width="100%" style="background:#fcfbf8; padding:0; margin:0;">
      <tr>
        <td align="center" style="padding:40px 20px;">
          <table role="presentation" cellpadding="0" cellspacing="0" width="600" style="max-width:600px; background:#ffffff; border:1px solid #e8e2ce; border-radius:16px; overflow:hidden;">
            <tr>
              <td style="background:#f2b90d; padding:24px 0; text-align:center;">
                <img src="https://st5.depositphotos.com/77796366/64800/v/600/depositphotos_648004930-stock-illustration-simple-bee-logo-vector-inspiration.jpg"
                     alt="Logo Api Connect" width="70" height="70"
                     style="border-radius:50%; object-fit:cover; box-shadow:0 2px 4px rgba(0,0,0,.2); display:block; margin:0 auto 10px;">
                <h1 style="margin:0; font-size:28px; color:#1c180d; font-weight:700;">Api Connect</h1>
              </td>
            </tr>
            <tr>
              <td style="padding:40px 30px 20px 30px;">
                <h2 style="font-size:22px; margin-top:0; color:#1c180d;">{$titulo}</h2>
                {$parrafosHtml}
                <div style="text-align:center; margin:35px 0 25px 0;">
                  <a href="{$loginUrlEsc}"
                     style="background-color:#f2b90d; color:#1c180d; text-decoration:none; padding:12px 30px; font-weight:600; border-radius:8px; display:inline-block; box-shadow:0 2px 4px rgba(0,0,0,.1);">
                    Ingresar a Api Connect
                  </a>
                </div>
                <p style="font-size:14px; color:#999; text-align:center; margin-top:30px;">
                  Si el botón no funciona, copia y pega este enlace en tu navegador:<br>
                  <a href="{$loginUrlEsc}" style="color:#f2b90d; text-decoration:none;">{$loginUrlEsc}</a>
                </p>
              </td>
            </tr>
            <tr>
              <td style="background:#f4f0e7; padding:20px 30px; text-align:center; font-size:13px; color:#6b6b5e;">
                © 2025 Api Connect — Innovación para la apicultura sostenible.<br>
                Este es un mensaje automático, por favor no respondas a este correo.
              </td>
            </tr>
          </table>
        </td>
      </tr>
    </table>
  </body>
</html>
HTML;
}

/* --------------- Entrada --------------- */
$raw    = file_get_contents('php://input');
$asJson = json_decode($raw, true);

// Campos comunes
$email = trim((string)(in_arr($asJson??[], 'email') ?? ($_POST['email'] ?? '')));
$pass  = (string)(in_arr($asJson??[], 'password','pass') ?? ($_POST['password'] ?? $_POST['pass'] ?? ''));

// rol: apicultor|cooperativa|operador|admin (default apicultor)
$rolRaw = strtolower(trim((string)(in_arr($asJson??[], 'role','rol','tipo') ?? ($_POST['role'] ?? $_POST['rol'] ?? $_POST['tipo'] ?? 'apicultor'))));
$rol    = in_array($rolRaw, ['apicultor','cooperativa','operador','admin'], true) ? $rolRaw : 'apicultor';

// Específicos
$nombre     = trim((string)(in_arr($asJson??[], 'name','nombre') ?? ($_POST['name'] ?? $_POST['nombre'] ?? '')));
$coop_name  = trim((string)(in_arr($asJson??[], 'coop_name','cooperativa_nombre') ?? ($_POST['coop_name'] ?? $_POST['cooperativa_nombre'] ?? '')));

// Cooperativa por id o código
$coop_id     = in_arr($asJson??[], 'coop_id','cooperativa_id') ?? ($_POST['coop_id'] ?? $_POST['cooperativa_id'] ?? null);
$coop_codigo = trim((string)(in_arr($asJson??[], 'coop_codigo','cooperativa_codigo') ?? ($_POST['coop_codigo'] ?? $_POST['cooperativa_codigo'] ?? '')));

// Teléfono (obligatorio para apicultor)
$telefono_raw = trim((string)(in_arr($asJson??[], 'telefono','phone','cel','celular') ?? ($_POST['telefono'] ?? $_POST['phone'] ?? $_POST['cel'] ?? $_POST['celular'] ?? '')));
$telefono     = normalize_msisdn($telefono_raw, defined('DEFAULT_CC') ? DEFAULT_CC : '+57');

/* -------- Validaciones mínimas -------- */
if ($email === '' || $pass === '')         fail(400, 'Campos incompletos');
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) fail(422, 'Email inválido');
if (mb_strlen($pass) < 6)                  fail(422, 'La contraseña debe tener mínimo 6 caracteres');

if ($rol === 'cooperativa') {
  if ($coop_name === '')                    fail(400, 'coop_name requerido');
} else { // apicultor / otros
  if ($nombre === '')                       fail(400, 'nombre requerido');
}
if ($rol === 'apicultor' && !$telefono)     fail(400, 'telefono requerido');

/* -------- Reglas de unicidad -------- */
$stmt = $mysqli->prepare('SELECT id FROM usuarios WHERE email=? LIMIT 1');
$stmt->bind_param('s', $email);
$stmt->execute();
if ($stmt->get_result()->fetch_assoc())    fail(409, 'El email ya existe en usuarios');

if ($telefono) {
  $chkT = $mysqli->prepare('SELECT id FROM usuarios WHERE telefono=? LIMIT 1');
  $chkT->bind_param('s', $telefono);
  $chkT->execute();
  if ($chkT->get_result()->fetch_assoc())  fail(409, 'El teléfono ya está registrado');
}

/* ---- Helper cooperativa por código ---- */
function findCoopIdByCodigo(mysqli $db, string $codigo) {
  if ($codigo === '') return null;
  $q = $db->prepare('SELECT id FROM cooperativas WHERE codigo=? LIMIT 1');
  $q->bind_param('s', $codigo);
  $q->execute();
  $r = $q->get_result()->fetch_assoc();
  return $r ? (int)$r['id'] : null;
}

/* --------------- Hash pass --------------- */
$hash = password_hash($pass, PASSWORD_BCRYPT);

/* ---- ¿Viene verificado por WhatsApp en la sesión? ---- */
$wppSess   = $_SESSION['wpp_otp'] ?? null;
$isVerified= (is_array($wppSess)
              && !empty($wppSess['verified'])
              && strcasecmp((string)$wppSess['email'], $email) === 0
              && (empty($telefono) || ($wppSess['phone'] ?? '') === $telefono));

$wpp_opt_in      = $isVerified ? 1 : 0;
$wpp_verified_at = $isVerified ? date('Y-m-d H:i:s') : null;

/* ------------- Registrar APICULTOR ------------- */
if ($rol === 'apicultor') {
  $cooperativa_id = null;

  if ($coop_id !== null && $coop_id !== '') {
    $cooperativa_id = (int)$coop_id;
    if ($cooperativa_id > 0) {
      $chk = $mysqli->prepare('SELECT id FROM cooperativas WHERE id=? LIMIT 1');
      $chk->bind_param('i', $cooperativa_id);
      $chk->execute();
      if (!$chk->get_result()->fetch_assoc())  fail(400, 'cooperativa_id no existe');
    } else {
      $cooperativa_id = null;
    }
  } elseif ($coop_codigo !== '') {
    $cooperativa_id = findCoopIdByCodigo($mysqli, $coop_codigo);
    if ($cooperativa_id === null)              fail(400, 'coop_codigo no existe');
  }

  // Inserta (otras columnas wpp_* quedan en NULL por default)
  $sql = 'INSERT INTO usuarios
            (nombre, email, password_hash, rol, cooperativa_id, telefono, wpp_opt_in, wpp_verified_at)
          VALUES (?,?,?,?,?,?,?,?)';
  $stmt = $mysqli->prepare($sql);
  $stmt->bind_param(
    'ssssisis',
    $nombre, $email, $hash, $rol,
    $cooperativa_id,   // i
    $telefono,         // s
    $wpp_opt_in,       // i
    $wpp_verified_at   // s (o NULL)
  );
  $stmt->execute();
  $uid = (int)$stmt->insert_id;

  // Limpia OTP si se usó
  if ($isVerified) unset($_SESSION['wpp_otp'], $_SESSION['wpp_verified_phone'], $_SESSION['wpp_verified_email']);

  // -------- Correo de bienvenida (bonito) --------
  if ($email !== '') {
    $parrafos = "
      <p style='font-size:16px; line-height:1.6; color:#706b5e; margin:0 0 12px 0;'>
        ¡Hola <strong>{$nombre}</strong>! Tu cuenta de <strong>apicultor</strong> se creó correctamente con el correo <strong>{$email}</strong>.
      </p>
      <p style='font-size:16px; line-height:1.6; color:#706b5e; margin:0 0 12px 0;'>
        Ahora formas parte de nuestra red de apicultores y cooperativas que usan tecnología para mejorar el cuidado y la producción de sus colmenas.
      </p>
      <p style='font-size:16px; line-height:1.6; color:#706b5e; margin:12px 0 6px 0;'>Desde tu panel podrás:</p>
      <ul style='font-size:16px; line-height:1.6; color:#706b5e; padding-left:20px; margin-top:5px;'>
        <li>Monitorear el estado de tus colmenas en tiempo real.</li>
        <li>Recibir recomendaciones automáticas de cosecha.</li>
        <li>Registrar enfermedades y umbrales ambientales.</li>
        <li>Compartir reportes con tu cooperativa.</li>
      </ul>
      <p style='font-size:14px; color:#6b6b5e; margin-top:18px;'>— Equipo Api Connect</p>
    ";
    $welcomeHtml = email_bonito('¡Bienvenido(a) a Api Connect! 🐝', $parrafos, $loginUrl);
    @send_mail($email, 'Tu cuenta en Api Connect está lista', $welcomeHtml);
  }

  echo json_encode([
    'ok'=>true,
    'message'=>'Apicultor registrado correctamente',
    'id'=>$uid,
    'rol'=>$rol,
    'cooperativa_id'=>$cooperativa_id,
    'telefono'=>$telefono,
    'wpp_opt_in'=>$wpp_opt_in,
    'needs_wpp_verify'=> !$isVerified
  ], JSON_UNESCAPED_UNICODE);
  exit;
}

/* ------------- Registrar COOPERATIVA ------------- */
if ($rol === 'cooperativa') {
  $chk = $mysqli->prepare('SELECT id FROM cooperativas WHERE email=? LIMIT 1');
  $chk->bind_param('s', $email);
  $chk->execute();
  if ($chk->get_result()->fetch_assoc())       fail(409, 'El email ya existe en cooperativas');

  $mysqli->begin_transaction();
  try {
    // 1) crea cooperativa con código temporal
    $tmpCodigo = 'COOP-TMP-'.bin2hex(random_bytes(3));
    $insCoop = $mysqli->prepare('INSERT INTO cooperativas (codigo, nombre, email) VALUES (?,?,?)');
    $insCoop->bind_param('sss', $tmpCodigo, $coop_name, $email);
    $insCoop->execute();
    $coopId = (int)$insCoop->insert_id;

    // 2) actualiza código definitivo COOP-00001
    $codigoReal = 'COOP-'.str_pad((string)$coopId, 5, '0', STR_PAD_LEFT);
    $upd = $mysqli->prepare('UPDATE cooperativas SET codigo=? WHERE id=?');
    $upd->bind_param('si', $codigoReal, $coopId);
    $upd->execute();

    // 3) crea usuario (rol cooperativa) vinculado a la cooperativa
    $insUser = $mysqli->prepare("
      INSERT INTO usuarios (nombre, email, password_hash, rol, cooperativa_id, telefono, wpp_opt_in, wpp_verified_at)
      VALUES (?,?,?,?,?,?,?,?)
    ");
    $insUser->bind_param('ssssisis', $coop_name, $email, $hash, $rol, $coopId, $telefono, $wpp_opt_in, $wpp_verified_at);
    $insUser->execute();
    $userId = (int)$insUser->insert_id;

    $mysqli->commit();

    if ($isVerified) unset($_SESSION['wpp_otp'], $_SESSION['wpp_verified_phone'], $_SESSION['wpp_verified_email']);

    // -------- Correo de bienvenida (bonito) --------
    if ($email !== '') {
      $parrafos = "
        <p style='font-size:16px; line-height:1.6; color:#706b5e; margin:0 0 12px 0;'>
          ¡Hola <strong>{$coop_name}</strong>! Se creó la cooperativa <strong>{$coop_name}</strong> con el código <strong>{$codigoReal}</strong>.
        </p>
        <p style='font-size:16px; line-height:1.6; color:#706b5e; margin:0 0 12px 0;'>
          Tu usuario quedó vinculado a esta cooperativa con el correo <strong>{$email}</strong>.
        </p>
        <p style='font-size:16px; line-height:1.6; color:#706b5e; margin:12px 0 6px 0;'>Desde tu panel podrás:</p>
        <ul style='font-size:16px; line-height:1.6; color:#706b5e; padding-left:20px; margin-top:5px;'>
          <li>Gestionar apicultores y revisar sus reportes.</li>
          <li>Configurar umbrales y notificaciones.</li>
          <li>Consolidar indicadores de producción.</li>
        </ul>
        <p style='font-size:14px; color:#6b6b5e; margin-top:18px;'>— Equipo Api Connect</p>
      ";
      $welcomeHtml = email_bonito('¡Cooperativa creada en Api Connect! 🐝', $parrafos, $loginUrl);
      @send_mail($email, 'Cooperativa creada en Api Connect', $welcomeHtml);
    }

    echo json_encode([
      'ok'=>true,
      'message'=>'Cooperativa y usuario creados',
      'cooperativa_id'=>$coopId,
      'cooperativa_codigo'=>$codigoReal,
      'usuario_id'=>$userId,
      'rol'=>$rol,
      'telefono'=>$telefono,
      'wpp_opt_in'=>$wpp_opt_in,
      'needs_wpp_verify'=> (!$isVerified && !empty($telefono))
    ], JSON_UNESCAPED_UNICODE);
    exit;
  } catch (Throwable $e) {
    $mysqli->rollback();
    fail(500, 'Error creando cooperativa: '.$e->getMessage());
  }
}

/* ----------------- Otros roles ----------------- */
$ins = $mysqli->prepare('
  INSERT INTO usuarios (nombre, email, password_hash, rol, telefono, wpp_opt_in, wpp_verified_at)
  VALUES (?,?,?,?,?,?,?)
');
$ins->bind_param('sssssis', $nombre, $email, $hash, $rol, $telefono, $wpp_opt_in, $wpp_verified_at);
$ins->execute();
$uid = (int)$ins->insert_id;

if ($isVerified) unset($_SESSION['wpp_otp'], $_SESSION['wpp_verified_phone'], $_SESSION['wpp_verified_email']);

// -------- Correo de bienvenida (bonito) --------
if ($email !== '') {
  $parrafos = "
    <p style='font-size:16px; line-height:1.6; color:#706b5e; margin:0 0 12px 0;'>
      ¡Hola <strong>{$nombre}</strong>! Tu cuenta (<strong>{$rol}</strong>) se creó correctamente con el correo <strong>{$email}</strong>.
    </p>
    <p style='font-size:16px; line-height:1.6; color:#706b5e; margin:0 0 12px 0;'>
      Ya puedes iniciar sesión para empezar a usar la plataforma.
    </p>
    <p style='font-size:14px; color:#6b6b5e; margin-top:18px;'>— Equipo Api Connect</p>
  ";
  $welcomeHtml = email_bonito('¡Bienvenido(a) a Api Connect! 🐝', $parrafos, $loginUrl);
  @send_mail($email, 'Tu cuenta en Api Connect está lista', $welcomeHtml);
}

echo json_encode([
  'ok'=>true,
  'message'=>'Usuario registrado',
  'id'=>$uid,
  'rol'=>$rol,
  'telefono'=>$telefono,
  'wpp_opt_in'=>$wpp_opt_in,
  'needs_wpp_verify'=> (!$isVerified && !empty($telefono))
], JSON_UNESCAPED_UNICODE);
