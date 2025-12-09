<?php
// backend/guardar_comentario.php
declare(strict_types=1);

require __DIR__ . '/boot.php';       // PDO $db, session, require_login(), config WAPP_*
require __DIR__ . '/whatsapp.php';   // wapp_send_text(), wapp_send_template()
require __DIR__ . '/mailer.php';     // send_mail()

if (!headers_sent()) {
  header('Content-Type: application/json; charset=utf-8');
  header('Cache-Control: no-store');
}

$resp = function(array $a, int $code=200){
  http_response_code($code);
  echo json_encode($a, JSON_UNESCAPED_UNICODE);
  exit;
};

/* ===== Helpers ===== */
function e(string $s): string {
  return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
function stars_html(int $n): string {
  $n = max(0, min(5, $n));
  return '<span style="color:#f2b90d">'.str_repeat('★',$n).'</span>'
       . '<span style="color:#ddd">'.str_repeat('★', 5-$n).'</span>';
}
function load_tpl(string $name): ?string {
  $path = __DIR__ . '/templates/' . $name;
  return is_file($path) ? (string)file_get_contents($path) : null;
}
function tpl_render(string $tpl, array $vars): string {
  $rep = [];
  foreach ($vars as $k => $v) $rep['{{'.$k.'}}'] = (string)$v;
  return strtr($tpl, $rep);
}
function app_base_url(): string {
  if (defined('APP_PUBLIC_BASE') && APP_PUBLIC_BASE) return rtrim((string)APP_PUBLIC_BASE, '/');
  $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS']!=='off') ? 'https' : 'http';
  $host   = $_SERVER['HTTP_HOST'] ?? 'localhost';
  return $scheme . '://' . $host . '/apimonitor';
}

try {
  // Usuario autor del comentario
  $me = require_login(); // ['id','nombre','email','rol','cooperativa_id',...]

  // PDO seguro
  $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
  if (defined('PDO::ATTR_EMULATE_PREPARES')) $db->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);

  // Entrada
  $raw = file_get_contents('php://input');
  $in  = json_decode($raw, true);
  if (!is_array($in)) $in = $_POST;
  if (!is_array($in)) $resp(['ok'=>false,'error'=>'JSON inválido'], 400);

  $texto       = trim((string)($in['texto_comentario'] ?? $in['comentario'] ?? ''));
  $calif       = (int)($in['calificacion'] ?? 0);     // 0..5
  $codigo      = trim((string)($in['codigo'] ?? '')); // código de lote
  $apicultorId = isset($in['apicultor_id']) ? (int)$in['apicultor_id'] : null;

  if ($texto === '' && $calif === 0) $resp(['ok'=>false,'error'=>'Agrega un comentario o una calificación'], 422);
  if ($calif < 0 || $calif > 5)      $resp(['ok'=>false,'error'=>'La calificación debe estar entre 0 y 5'], 422);

  // Resolver lote/apicultor desde el código
  $loteId = null;
  if ($codigo !== '') {
    $st = $db->prepare("SELECT id, apicultor_id FROM lotes WHERE codigo = :c LIMIT 1");
    $st->execute([':c'=>$codigo]);
    if ($r = $st->fetch(PDO::FETCH_ASSOC)) {
      $loteId = (int)$r['id'];
      if (!$apicultorId && !empty($r['apicultor_id'])) $apicultorId = (int)$r['apicultor_id'];
    }
  }

  // Columnas disponibles en comentarios
  $stCols = $db->prepare("
    SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME='comentarios'
  ");
  $stCols->execute();
  $cols = $stCols->fetchAll(PDO::FETCH_COLUMN);

  $hasCodigo      = in_array('codigo',       $cols, true);
  $hasLoteId      = in_array('lote_id',      $cols, true);
  $hasApicultorId = in_array('apicultor_id', $cols, true);
  $hasFecha       = in_array('fecha',        $cols, true);
  $hasAutorId     = in_array('autor_id',     $cols, true);

  // Insert flexible
  if ($hasCodigo || $hasLoteId || $hasApicultorId || $hasFecha || $hasAutorId) {
    $fields = ['texto_comentario','calificacion'];
    $values = [':t',':c'];
    $params = [':t'=>$texto, ':c'=>$calif];

    if ($hasCodigo)      { $fields[]='codigo';       $values[]=':cod'; $params[':cod']=($codigo!==''?$codigo:null); }
    if ($hasLoteId)      { $fields[]='lote_id';      $values[]=':lote'; $params[':lote']=($loteId?:null); }
    if ($hasApicultorId) { $fields[]='apicultor_id'; $values[]=':api';  $params[':api']=($apicultorId?:null); }
    if ($hasAutorId)     { $fields[]='autor_id';     $values[]=':au';   $params[':au']=(int)$me['id']; }
    if ($hasFecha)       { $fields[]='fecha';        $values[]='NOW()'; }

    $sql = "INSERT INTO comentarios (".implode(',', $fields).") VALUES (".implode(',', $values).")";
    $st  = $db->prepare($sql);
    $st->execute($params);
  } else {
    $sql = "INSERT INTO comentarios (texto_comentario, calificacion, fecha)
            VALUES (:t, :c, NOW())";
    $st = $db->prepare($sql);
    $st->execute([':t'=>$texto, ':c'=>$calif]);
  }

  $newId = (int)$db->lastInsertId();

  /* ===== Notificación WhatsApp (apicultor) ===== */
  $wppResult = ['ok'=>false,'skipped'=>true,'reason'=>'sin-destinatario'];

  // Traer apicultor (+ cooperativa_id) para notificaciones
  $u = null;
  if ($apicultorId) {
    $uq = $db->prepare("SELECT nombre, telefono, wpp_opt_in, email, cooperativa_id FROM usuarios WHERE id = :id LIMIT 1");
    $uq->execute([':id'=>$apicultorId]);
    $u = $uq->fetch(PDO::FETCH_ASSOC);
  }

  if ($u) {
    $telefono = trim((string)($u['telefono'] ?? ''));
    $optIn    = (int)($u['wpp_opt_in'] ?? 0);
    if ($telefono !== '' && $optIn === 1) {
      $autor = trim((string)($me['nombre'] ?? $me['email'] ?? ('Usuario '.$me['id'])));
      $colRef = ($codigo !== '' ? " (lote {$codigo})" : '');
      $extra  = ($calif > 0 ? "\nCalificación: {$calif}/5" : '');
      $mensaje = "Nuevo comentario{$colRef}:\n"
               . "“{$texto}”{$extra}\n"
               . "— {$autor}";
      $wppResult = wapp_send_text($telefono, $mensaje);
    } else {
      $wppResult = ['ok'=>false,'skipped'=>true,'reason'=>'no-opt-in-o-sin-telefono'];
    }
  } else {
    $wppResult = ['ok'=>false,'skipped'=>true,'reason'=>'apicultor-no-encontrado'];
  }

  /* ===== Envío de EMAIL (apicultor + cooperativa) ===== */
  $emailResult = ['ok'=>false,'recipients'=>[]];

  if ($u) {
    // Construir lista de destinatarios
    $recips = [];
    $apicultorEmail = trim((string)($u['email'] ?? ''));
    if ($apicultorEmail !== '') $recips[] = $apicultorEmail;

    // Resolver email de cooperativa
    $coopEmail = '';
    $coopName  = '';
    $cid = isset($u['cooperativa_id']) ? (int)$u['cooperativa_id'] : 0;
    if ($cid > 0) {
      // 1) Si cooperativa también es un usuario
      $q1 = $db->prepare("SELECT email, nombre, rol FROM usuarios WHERE id = :id LIMIT 1");
      $q1->execute([':id'=>$cid]);
      if ($r1 = $q1->fetch(PDO::FETCH_ASSOC)) {
        $ce = trim((string)($r1['email'] ?? ''));
        if ($ce !== '') { $coopEmail = $ce; $coopName = (string)($r1['nombre'] ?? ''); }
      }
      // 2) Si existe tabla 'cooperativas', úsala como respaldo
      if ($coopEmail === '') {
        try {
          $q2 = $db->prepare("SELECT email, nombre FROM cooperativas WHERE id = :id LIMIT 1");
          $q2->execute([':id'=>$cid]);
          if ($r2 = $q2->fetch(PDO::FETCH_ASSOC)) {
            $ce = trim((string)($r2['email'] ?? ''));
            if ($ce !== '') { $coopEmail = $ce; $coopName = (string)($r2['nombre'] ?? ''); }
          }
        } catch (Throwable $ign) { /* tabla puede no existir */ }
      }
    }
    if ($coopEmail !== '' && !in_array($coopEmail, $recips, true)) $recips[] = $coopEmail;

    if ($recips) {
      $autor   = trim((string)($me['nombre'] ?? $me['email'] ?? ('Usuario '.$me['id'])));
      $loteTxt = $codigo !== '' ? $codigo : ($loteId ? ('#'.$loteId) : '—');
      $ahora   = date('Y-m-d H:i:s');

      $base   = app_base_url();
      $linkC  = $base . '/comentarios.html';
      $linkL  = $codigo !== '' ? ($base . '/lote.html?codigo=' . urlencode($codigo)) : $linkC;

      $tpl = load_tpl('email_alerta_comentario.html');
      if (!$tpl) {
        // Fallback ultra simple por si falta el archivo (no se usa si el archivo existe)
        $tpl = '
          <div style="font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif">
            <h2>💬 Nuevo comentario recibido</h2>
            <p><b>Cliente:</b> {{cliente}}</p>
            <p><b>Lote:</b> {{codigo_lote}}</p>
            <p><b>Calificación:</b> ⭐ {{calificacion}} / 5</p>
            <p><b>Comentario:</b> “{{comentario}}”</p>
            <p style="color:#777">Fecha: {{fecha}}</p>
          </div>';
      }

      $html = tpl_render($tpl, [
        'cliente'      => e($autor),
        'codigo_lote'  => e($loteTxt),
        'calificacion' => (string)$calif,
        'comentario'   => e($texto),
        'fecha'        => $ahora,
    ]);

    $subject   = '💬 Nuevo comentario recibido' . ($loteTxt ? " (lote $loteTxt)" : '');
    $sendInfo  = send_mail($recips, $subject, $html);
    $emailResult = ['ok'=>!empty($sendInfo['ok']), 'recipients'=>$recips, 'detail'=>$sendInfo];
    }
  }

  $resp([
    'ok'            => true,
    'message'       => 'Comentario guardado',
    'id'            => $newId,
    'codigo'        => ($codigo !== '' ? $codigo : null),
    'lote_id'       => ($loteId ?: null),
    'apicultor_id'  => ($apicultorId ?: null),
    'wpp'           => $wppResult,
    'email'         => $emailResult
  ]);
} catch (Throwable $e) {
  $resp(['ok'=>false,'error'=>'Servidor','detail'=>$e->getMessage()], 500);
}
