<?php
// backend/guardar_datos.php
declare(strict_types=1);

// ====== Cabeceras (incluye CORS para ESP32) ======
if (!headers_sent()) {
  header('Content-Type: application/json; charset=utf-8');
  header('Cache-Control: no-store');
  header('Access-Control-Allow-Origin: *');
}

require_once __DIR__ . '/boot.php';   // $db (PDO), $mysqli, UTF-8 ok
require_once __DIR__ . '/mailer.php'; // send_mail()

// Incluye SIEMPRE tu conexion.php (requisito) — quedará disponible $conn (mysqli)
$__CONN_FILE = __DIR__ . '/conexion.php';
if (is_file($__CONN_FILE)) {
  include_once $__CONN_FILE;
}

// ====== ATAJO: modo legacy activable con ?legacy=1 para usar tu bloque mysqli “tal cual” ======
if (isset($_GET['legacy']) && $_GET['legacy'] == '1') {
  header("Access-Control-Allow-Origin: *");
  header("Content-Type: application/json; charset=UTF-8");

  if (!isset($conn) || !$conn instanceof mysqli) {
    echo json_encode(["status" => "error", "message" => "Conexión mysqli no disponible"]);
    exit;
  }

  if (isset($_POST['colmena_id']) &&
      isset($_POST['temperatura_externa']) &&
      isset($_POST['humedad']) &&
      isset($_POST['temperatura_interna']) &&
      isset($_POST['co2_level'])) {

      $colmena_id          = intval($_POST['colmena_id']);
      $temperatura_externa = floatval($_POST['temperatura_externa']);
      $humedad             = floatval($_POST['humedad']);
      $temperatura_interna = floatval($_POST['temperatura_interna']);
      $co2_level           = $conn->real_escape_string($_POST['co2_level']);

      $sql = "INSERT INTO lecturas (colmena_id, temperatura_externa, humedad, temperatura_interna, co2_level, timestamp_lectura)
              VALUES ($colmena_id, $temperatura_externa, $humedad, $temperatura_interna, '$co2_level', NOW())";

      if ($conn->query($sql) === TRUE) {
          echo json_encode(["status" => "success", "message" => "Datos guardados correctamente", "mode" => "legacy"]);
      } else {
          echo json_encode(["status" => "error", "message" => "Error al guardar datos: " . $conn->error, "mode" => "legacy"]);
      }

  } else {
      echo json_encode(["status" => "error", "message" => "Parámetros incompletos", "mode" => "legacy"]);
  }

  if (isset($conn) && $conn instanceof mysqli) { $conn->close(); }
  exit;
}

// ====== Helpers comunes ======
$resp = function(array $a, int $code=200){
  http_response_code($code);
  echo json_encode($a, JSON_UNESCAPED_UNICODE);
  exit;
};

function read_input(): array {
  $raw = file_get_contents('php://input');
  $in  = json_decode($raw, true);
  if (!is_array($in) || empty($in)) {
    $in = array_merge($_GET ?? [], $_POST ?? []);
  }
  return $in;
}
function pick($a, array $keys, $def=null){
  foreach ($keys as $k) if (isset($a[$k]) && $a[$k] !== '') return $a[$k];
  return $def;
}
function toFloatOrNull($v){
  if ($v === null || $v === '') return null;
  $n = floatval($v);
  return is_finite($n) ? $n : null;
}
function parse_ts_from_fecha_hora(?string $fecha, ?string $hora): string {
  $fecha = $fecha ? trim($fecha) : '';
  $hora  = $hora  ? trim($hora)  : '';
  if ($fecha && !$hora) $hora = date('H:i:s');
  if ($fecha && $hora) {
    $fecha = str_replace('/', '-', $fecha);
    $okF = preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha);
    $okH = preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $hora);
    if ($okF && $okH) {
      if (strlen($hora)===5) $hora .= ':00';
      $ts = strtotime("$fecha $hora");
      if ($ts !== false) return date('Y-m-d H:i:s', $ts);
    }
  }
  return date('Y-m-d H:i:s');
}

// --- Cargar plantilla desde backend/templates (para override del heredoc) ---
if (!function_exists('load_tpl')) {
  function load_tpl(string $name): ?string {
    $path = __DIR__ . '/templates/' . $name;
    return is_file($path) ? (string)file_get_contents($path) : null;
  }
}

/* --- Teléfono + WhatsApp --- */
function normalize_phone(string $p): string {
  $p = trim($p);
  $p = preg_replace('/[^\d+]/', '', $p) ?? '';
  if ($p === '') return '';
  if ($p[0] !== '+') {
    if (preg_match('/^57\d{10}$/', $p)) return '+'.$p;
    if (preg_match('/^\d{10}$/', $p))   return '+57'.$p;
  }
  return $p;
}
function wapp_send_text(string $to, string $text): array {
  $to = normalize_phone($to);
  if ($to === '' || $text === '') {
    return ['ok'=>false, 'error'=>'to/text vacíos', 'http'=>null, 'provider'=>'none'];
  }
  $provider = defined('WAPP_PROVIDER') ? WAPP_PROVIDER : 'callmebot';
  try {
    if ($provider === 'cloud') {
      $token = defined('WAPP_TOKEN') ? WAPP_TOKEN : (defined('WAPP_CLOUD_TOKEN') ? WAPP_CLOUD_TOKEN : '');
      $pnid  = defined('WAPP_PHONE_NUMBER_ID') ? WAPP_PHONE_NUMBER_ID : '';
      if ($token === '' || $pnid === '') {
        return ['ok'=>false,'error'=>'Config Cloud incompleta','http'=>null,'provider'=>'cloud'];
      }
      $url = "https://graph.facebook.com/v20.0/{$pnid}/messages";
      $payload = [
        'messaging_product' => 'whatsapp',
        'to'   => ltrim($to, '+'),
        'type' => 'text',
        'text' => ['body' => $text],
      ];
      $ch = curl_init($url);
      curl_setopt_array($ch, [
        CURLOPT_HTTPHEADER     => [
          'Content-Type: application/json',
          'Authorization: Bearer '.$token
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
      if ($err)  return ['ok'=>false,'error'=>"cURL: $err",'http'=>$http?:0,'raw'=>$res,'provider'=>'cloud'];
      if ($http < 200 || $http >= 300) return ['ok'=>false,'error'=>"HTTP $http",'http'=>$http,'raw'=>$res,'provider'=>'cloud'];
      return ['ok'=>true,'http'=>$http,'raw'=>json_decode((string)$res,true),'provider'=>'cloud'];
    }

    // CallMeBot
    $key = defined('WAPP_CALLMEBOT_KEY') ? WAPP_CALLMEBOT_KEY : (defined('CALLMEBOT_APIKEY') ? CALLMEBOT_APIKEY : '');
    if ($key === '') {
      return ['ok'=>false,'error'=>'CALLMEBOT_APIKEY no configurado','http'=>null,'provider'=>'callmebot'];
    }
    $num  = ltrim($to, '+');
    $msg  = urlencode($text);
    $url  = "https://api.callmebot.com/whatsapp.php?phone={$num}&text={$msg}&apikey=".urlencode($key);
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
    if ($err)  return ['ok'=>false,'error'=>"cURL: $err",'http'=>$http?:0,'raw'=>$res,'provider'=>'callmebot'];
    if ($http < 200 || $http >= 300) return ['ok'=>false,'error'=>"HTTP $http",'http'=>$http,'raw'=>$res,'provider'=>'callmebot'];
    $body = (string)$res;
    $ok = stripos($body, 'Message queued') !== false || stripos($body, 'Message sent') !== false;
    return ['ok'=>$ok,'http'=>$http,'raw'=>$body,'error'=>$ok?null:'Respuesta inesperada','provider'=>'callmebot'];

  } catch (Throwable $e) {
    return ['ok'=>false,'error'=>$e->getMessage(),'http'=>null,'provider'=>$provider];
  }
}

/* --- Anti-spam de alertas por colmena/tipo --- */
function alerts_table_ensure(PDO $db): void {
  $db->exec("
    CREATE TABLE IF NOT EXISTS alertas_envios (
      colmena_id INT NOT NULL,
      tipo       VARCHAR(32) NOT NULL,
      last_sent  DATETIME NOT NULL,
      PRIMARY KEY (colmena_id, tipo)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
  ");
}
function can_send_alert(PDO $db, int $colmenaId, string $tipo, int $gapMin): bool {
  $st = $db->prepare("SELECT last_sent FROM alertas_envios WHERE colmena_id=:c AND tipo=:t");
  $st->execute([':c'=>$colmenaId, ':t'=>$tipo]);
  $row = $st->fetch();
  if (!$row) return true;
  return (time() - strtotime($row['last_sent'])) >= ($gapMin*60);
}
function mark_alert_sent(PDO $db, int $colmenaId, string $tipo): void {
  $st = $db->prepare("
    INSERT INTO alertas_envios (colmena_id, tipo, last_sent)
    VALUES (:c, :t, NOW())
    ON DUPLICATE KEY UPDATE last_sent = VALUES(last_sent)
  ");
  $st->execute([':c'=>$colmenaId, ':t'=>$tipo]);
}

/* ---------------- Main ---------------- */
try {
  $in = read_input();

  $colmenaId = (int) pick($in, ['colmena_id','id_colmena']);
  if ($colmenaId <= 0) $resp(['ok'=>false,'error'=>'colmena_id requerido'], 400);

  // Sensores
  $tInt = toFloatOrNull(pick($in, ['temperatura_interna','temp_interna','t_interna','ti']));
  $tExt = toFloatOrNull(pick($in, ['temperatura_externa','temp_externa','t_externa','te']));
  $hum  = toFloatOrNull(pick($in, ['humedad','humedad_externa','humidity','hum']));

  // CO2: acepta string (VL/LO/MD/HI/VH) o numérico (ppm)
  $co2Raw = pick($in, ['co2_level','co2','co2_ppm','co2_cat','co2_categoria'], null);
  $co2Str = null;   // ej. "LO"
  $co2Num = null;   // ej. 1500.0
  if ($co2Raw !== null && $co2Raw !== '') {
    if (is_numeric($co2Raw)) {
      $co2Num = (float)$co2Raw;
    } else {
      $co2Str = strtoupper(trim((string)$co2Raw));
    }
  }

  // Timestamp
  $fecha     = pick($in, ['fecha']);
  $hora      = pick($in, ['hora']);
  $tsDirecto = pick($in, ['timestamp','fecha_hora','ts','timestamp_lectura']);
  if ($tsDirecto) {
    $ts = date('Y-m-d H:i:s', strtotime((string)$tsDirecto) ?: time());
  } else {
    $ts = parse_ts_from_fecha_hora($fecha, $hora);
  }

  // Columnas reales en lecturas
  $stCols = $db->prepare("
    SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME='lecturas'
  ");
  $stCols->execute();
  $cols = array_map('strtolower', $stCols->fetchAll(PDO::FETCH_COLUMN));
  $has = function(string $c) use ($cols){ return in_array(strtolower($c), $cols, true); };

  // INSERT dinámico
  $fields = ['colmena_id'];
  $ph     = [':colmena_id'];
  $params = [':colmena_id' => $colmenaId];

  if ($tInt !== null && $has('temperatura_interna')) { $fields[]='temperatura_interna'; $ph[]=':ti'; $params[':ti']=$tInt; }
  if ($tExt !== null && $has('temperatura_externa')) { $fields[]='temperatura_externa'; $ph[]=':te'; $params[':te']=$tExt; }

  if ($hum !== null) {
    if ($has('humedad')) { $fields[]='humedad'; $ph[]=':hum'; $params[':hum']=$hum; }
    elseif ($has('humedad_externa')) { $fields[]='humedad_externa'; $ph[]=':hum'; $params[':hum']=$hum; }
  }

  // co2_level en tu BD es VARCHAR(5) — guardo string o, si llegó numérico, lo meto como texto
  if ($has('co2_level')) {
    if ($co2Str !== null) { $fields[]='co2_level'; $ph[]=':co2l'; $params[':co2l']=$co2Str; }
    elseif ($co2Num !== null) { $fields[]='co2_level'; $ph[]=':co2l'; $params[':co2l']=(string)$co2Num; }
  }

  if ($has('fecha') && $has('hora')) {
    $fields[]='fecha'; $ph[]=':f'; $params[':f']=substr($ts,0,10);
    $fields[]='hora';  $ph[]=':h'; $params[':h']=substr($ts,11,8);
  }
  if ($has('timestamp_lectura')) {
    $fields[]='timestamp_lectura'; $ph[]=':ts'; $params[':ts']=$ts;
  }
  if (count($fields) === 1 && $has('timestamp_lectura')) {
    $fields[]='timestamp_lectura'; $ph[]=':ts'; $params[':ts']=$ts;
  }

  $sql = "INSERT INTO lecturas (".implode(',', $fields).") VALUES (".implode(',', $ph).")";
  $st  = $db->prepare($sql);
  $st->execute($params);
  $newId = (int)$db->lastInsertId();

  /* ----------- Umbrales + Notificaciones ----------- */
  $stC = $db->prepare("SELECT c.nombre AS colmena_nombre, c.apicultor_id FROM colmenas c WHERE c.id=:id LIMIT 1");
  $stC->execute([':id'=>$colmenaId]);
  $col = $stC->fetch() ?: [];

  $apicultorId = (int)($col['apicultor_id'] ?? 0);
  $colName     = (string)($col['colmena_nombre'] ?? "Colmena {$colmenaId}");

  $alerts    = [];
  $wppSends  = [];
  $emailsArr = [];   // múltiples correos (uno por violación)
  $emailInfo = null; // compat: último correo
  $anySentOK = false;

  if ($apicultorId > 0) {
    $stU = $db->prepare("
        SELECT * FROM umbrales
        WHERE apicultor_id=:aid
        ORDER BY updated_at DESC
        LIMIT 1"
      );
    $stU->execute([':aid'=>$apicultorId]);
    $umb = $stU->fetch();

    if ($umb) {
      $get = function(array $names) use ($umb){
        foreach ($names as $n) if (isset($umb[$n]) && $umb[$n] !== null) return (float)$umb[$n];
        return null;
      };
      $minTi = $get(['temp_int_min','temperatura_interna_min']);
      $maxTi = $get(['temp_int_max','temperatura_interna_max']);
      $minTe = $get(['temp_ext_min','temperatura_externa_min']);
      $maxTe = $get(['temp_ext_max','temperatura_externa_max']);
      $minHu = $get(['hum_min','humedad_min']);
      $maxHu = $get(['hum_max','humedad_max']);
      $minC2 = $get(['co2_min']);
      $maxC2 = $get(['co2_max']);

      if ($tInt !== null) {
        if ($minTi !== null && $tInt < $minTi) $alerts[] = ['tipo'=>'temp_interna_baja','msg'=>"Temp. interna BAJA ({$tInt}°C < {$minTi}°C)"];
        if ($maxTi !== null && $tInt > $maxTi) $alerts[] = ['tipo'=>'temp_interna_alta','msg'=>"Temp. interna ALTA ({$tInt}°C > {$maxTi}°C)"];
      }
      if ($tExt !== null) {
        if ($minTe !== null && $tExt < $minTe) $alerts[] = ['tipo'=>'temp_externa_baja','msg'=>"Temp. externa BAJA ({$tExt}°C < {$minTe}°C)"];
        if ($maxTe !== null && $tExt > $maxTe) $alerts[] = ['tipo'=>'temp_externa_alta','msg'=>"Temp. externa ALTA ({$tExt}°C > {$maxTe}°C)"];
      }
      if ($hum !== null) {
        if ($minHu !== null && $hum < $minHu) $alerts[] = ['tipo'=>'humedad_baja','msg'=>"Humedad BAJA ({$hum}% < {$minHu}%)"];
        if ($maxHu !== null && $hum > $maxHu) $alerts[] = ['tipo'=>'humedad_alta','msg'=>"Humedad ALTA ({$hum}% > {$maxHu}%)"];
      }
      // Solo compara CO2 si llegó numérico (ppm) y existen min/max
      if ($co2Num !== null) {
        if ($minC2 !== null && $co2Num < $minC2) $alerts[] = ['tipo'=>'co2_bajo','msg'=>"CO₂ BAJO ({$co2Num} < {$minC2})"];
        if ($maxC2 !== null && $co2Num > $maxC2) $alerts[] = ['tipo'=>'co2_alto','msg'=>"CO₂ ALTO ({$co2Num} > {$maxC2})"];
      }

      // Destino (apicultor y posible cooperativa)
      $stU2 = $db->prepare("SELECT * FROM usuarios WHERE id=:id LIMIT 1");
      $stU2->execute([':id'=>$apicultorId]);
      $usr = $stU2->fetch(PDO::FETCH_ASSOC);

      if ($alerts) {
        alerts_table_ensure($db);
        $rlMin = defined('WAPP_RATE_LIMIT_MIN') ? (int)WAPP_RATE_LIMIT_MIN : 30;

        // Plantilla HTML bonita (un correo por violación)
        $tpl = <<<'HTML'
<!doctype html>
<html lang="es">
  <head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Alerta de umbral — Api Connect</title>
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
                <h1 style="margin:0; font-size:26px; color:#1c180d; font-weight:700;">Api Connect</h1>
              </td>
            </tr>
            <tr>
              <td style="padding:40px 30px 20px 30px;">
                <h2 style="font-size:22px; margin-top:0; color:#1c180d;">⚠ Alerta: umbral excedido</h2>
                <p style="font-size:16px; line-height:1.6; color:#706b5e;">
                  Se ha detectado que una variable superó los límites establecidos en los umbrales de tus colmenas.
                </p>
                <table cellpadding="0" cellspacing="0" width="100%" style="margin-top:25px; border-collapse:collapse;">
                  <tr>
                    <td style="padding:10px; border:1px solid #e8e2ce; border-radius:8px; background:#fff7ed;">
                      <p style="margin:0; font-size:15px;"><strong>Colmena:</strong> {{colmena}}</p>
                      <p style="margin:6px 0 0 0; font-size:15px;"><strong>Variable:</strong> {{variable}}</p>
                      <p style="margin:6px 0 0 0; font-size:15px;"><strong>Valor registrado:</strong> {{valor_actual}}</p>
                      <p style="margin:6px 0 0 0; font-size:15px;"><strong>Umbral {{umbral_lbl}} permitido:</strong> {{umbral_val}}</p>
                      <p style="margin:6px 0 0 0; font-size:15px;"><strong>Fecha y hora:</strong> {{fecha}}</p>
                    </td>
                  </tr>
                </table>
                <div style="text-align:center; margin:35px 0 25px 0;">
                  <a href="http://localhost/apimonitor/umbrales.html"
                     style="background-color:#f2b90d; color:#1c180d; text-decoration:none; padding:12px 30px; font-weight:600; border-radius:8px; display:inline-block; box-shadow:0 2px 4px rgba(0,0,0,.1);">
                    Ver umbrales en Api Connect
                  </a>
                </div>
                <p style="font-size:14px; color:#999; text-align:center; margin-top:30px;">
                  Si el botón no funciona, copia y pega este enlace en tu navegador:<br>
                  <a href="http://localhost/apimonitor/umbrales.html" style="color:#f2b90d; text-decoration:none;">http://localhost/apimonitor/umbrales.html</a>
                </p>
              </td>
            </tr>
            <tr>
              <td style="background:#f4f0e7; padding:20px 30px; text-align:center; font-size:13px; color:#6b6b5e;">
                © 2025 Api Connect — Monitoreo inteligente para la apicultura.<br>
                Esta alerta se genera automáticamente según tus configuraciones de umbral.
              </td>
            </tr>
          </table>
        </td>
      </tr>
    </table>
  </body>
</html>
HTML;

        // --- Override opcional con archivo backend/templates/email_alerta_umbral.html ---
        if (($__tplFile = load_tpl('email_alerta_umbral.html'))) {
          $tpl = $__tplFile;
        }

        foreach ($alerts as $a) {
          $tipo = $a['tipo'];

          // Rate-limit por tipo
          if (!can_send_alert($db, $colmenaId, $tipo, $rlMin)) {
            $wppSends[] = ['tipo'=>$tipo, 'ok'=>false, 'skipped'=>'rate-limit'];
            continue;
          }

          // Mensaje para WhatsApp (si aplica)
          $msg = "⚠️ Alerta en \"{$colName}\":\n{$a['msg']}\n{$ts}";

          $okWpp = false;
          if ($usr && (int)($usr['wpp_opt_in'] ?? 0) === 1 && !empty($usr['telefono'])) {
            $to = trim((string)$usr['telefono']);
            $send = wapp_send_text($to, $msg);
            $okWpp = !empty($send['ok']);
            $wppSends[] = ['tipo'=>$tipo, 'ok'=>$okWpp, 'detail'=>$send];
          }

          // Mapear variable/umbral/valor
          $label = 'Variable'; $unit = ''; $val = null; $umbral = null; $esBajo = false;
          switch ($tipo) {
            case 'temp_interna_baja': $label='Temperatura interna'; $unit='°C'; $val=$tInt; $umbral=$minTi; $esBajo=true;  break;
            case 'temp_interna_alta': $label='Temperatura interna'; $unit='°C'; $val=$tInt; $umbral=$maxTi; $esBajo=false; break;
            case 'temp_externa_baja': $label='Temperatura externa'; $unit='°C'; $val=$tExt; $umbral=$minTe; $esBajo=true;  break;
            case 'temp_externa_alta': $label='Temperatura externa'; $unit='°C'; $val=$tExt; $umbral=$maxTe; $esBajo=false; break;
            case 'humedad_baja':      $label='Humedad';            $unit='%';  $val=$hum;  $umbral=$minHu; $esBajo=true;  break;
            case 'humedad_alta':      $label='Humedad';            $unit='%';  $val=$hum;  $umbral=$maxHu; $esBajo=false; break;
            case 'co2_bajo':          $label='CO₂';                $unit='ppm';$val=$co2Num; $umbral=$minC2; $esBajo=true;  break;
            case 'co2_alto':          $label='CO₂';                $unit='ppm';$val=$co2Num; $umbral=$maxC2; $esBajo=false; break;
          }

          $umbralLbl   = $esBajo ? 'mínimo' : 'máximo';
          $flecha      = $esBajo ? '↓' : '↑';
          $valorAct    = ($val === null) ? '—' : (round((float)$val, 1).' '.$unit);
          $valorUmbral = ($umbral === null) ? '—' : (round((float)$umbral, 1).' '.$unit);

          // Construir HTML por violación
          $html = strtr($tpl, [
            '{{colmena}}'      => $colName,
            '{{variable}}'     => $label . ($esBajo ? ' (por debajo)' : ' (por encima)'),
            '{{valor_actual}}' => $valorAct,
            '{{umbral_lbl}}'   => $umbralLbl,
            '{{umbral_val}}'   => $valorUmbral,
            '{{umbral_max}}'   => $valorUmbral, // soporte para tu template externo
            '{{fecha}}'        => $ts,
          ]);

          // ========= NUEVO: Apicultor + Cooperativa como destinatarios =========
          $recips = [];
          if ($usr && !empty($usr['email'])) {
            $recips[] = (string)$usr['email'];
          }

          // Buscar cooperativa del apicultor y su email
          $coopEmail = '';
          $cid = 0;
          if ($usr && array_key_exists('cooperativa_id', $usr)) {
            $cid = (int)$usr['cooperativa_id'];
          }
          if ($cid > 0) {
            // 1) ¿Coop como usuario?
            try {
              $q1 = $db->prepare("SELECT email FROM usuarios WHERE id=:id LIMIT 1");
              $q1->execute([':id'=>$cid]);
              if ($r1 = $q1->fetch(PDO::FETCH_ASSOC)) {
                $ce = trim((string)($r1['email'] ?? ''));
                if ($ce !== '') $coopEmail = $ce;
              }
            } catch (Throwable $ign) {}
            // 2) ¿Tabla cooperativas?
            if ($coopEmail === '') {
              try {
                $q2 = $db->prepare("SELECT email FROM cooperativas WHERE id=:id LIMIT 1");
                $q2->execute([':id'=>$cid]);
                if ($r2 = $q2->fetch(PDO::FETCH_ASSOC)) {
                  $ce = trim((string)($r2['email'] ?? ''));
                  if ($ce !== '') $coopEmail = $ce;
                }
              } catch (Throwable $ign) {}
            }
          }
          if ($coopEmail !== '' && !in_array($coopEmail, $recips, true)) {
            $recips[] = $coopEmail;
          }

          // Envío de correo (uno por violación) a múltiples destinatarios
          if ($recips) {
            $subject  = "⚠ {$label} {$flecha} — {$colName}";
            $sendInfo = send_mail($recips, $subject, $html);
            $emailsArr[] = ['tipo'=>$tipo, 'ok'=>!empty($sendInfo['ok']), 'recipients'=>$recips, 'detail'=>$sendInfo];
            $emailInfo = $sendInfo; // compat: último
            if (!empty($sendInfo['ok'])) {
              $anySentOK = true;
              mark_alert_sent($db, $colmenaId, $tipo);
            }
          } else {
            $emailsArr[] = ['tipo'=>$tipo, 'ok'=>false, 'recipients'=>[], 'detail'=>['error'=>'Sin destinatarios']];
          }

          // Si WhatsApp fue OK pero correo no, igualmente marca para evitar spam
          if ($okWpp && (!$emailInfo || empty($emailInfo['ok']))) {
            $anySentOK = true;
            mark_alert_sent($db, $colmenaId, $tipo);
          }
        }
      }
    }
  }

  $resp([
    'ok' => true,
    'mode' => 'pdo',
    'id' => $newId,
    'saved_columns' => $fields,
    'ts' => $ts,
    'alerts' => $alerts,
    'wpp' => $wppSends,
    'emails' => $emailsArr, // nuevos: todos los envíos (incluye coop cuando aplique)
    'email' => $emailInfo,  // compat: último envío
  ]);

} catch (Throwable $e) {
  $resp(['ok'=>false,'error'=>'Servidor','detail'=>$e->getMessage()], 500);
}
