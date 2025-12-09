<?php
require_once __DIR__.'/boot.php';
header('Content-Type: application/json; charset=utf-8');

$mask = function($s){ if($s==='') return ''; return substr($s,0,2).'*****'.substr($s,-2); };

echo json_encode([
  'MAIL_TRANSPORT' => defined('MAIL_TRANSPORT')?MAIL_TRANSPORT:null,
  'SMTP_HOST'      => defined('SMTP_HOST')?SMTP_HOST:null,
  'SMTP_PORT'      => defined('SMTP_PORT')?SMTP_PORT:null,
  'SMTP_SECURE'    => defined('SMTP_SECURE')?SMTP_SECURE:null,
  'SMTP_USER'      => defined('SMTP_USER')?$mask(SMTP_USER):null,
  'SMTP_PASS'      => defined('SMTP_PASS')?$mask(SMTP_PASS):null,
  'EMAIL_FROM'     => defined('EMAIL_FROM')?EMAIL_FROM:null,
], JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE);
