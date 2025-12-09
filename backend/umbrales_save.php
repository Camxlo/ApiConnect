<?php
header('Content-Type: application/json; charset=utf-8');
require __DIR__ . '/boot.php';

$resp = function($arr, $code=200){ http_response_code($code); echo json_encode($arr, JSON_UNESCAPED_UNICODE); exit; };

try {
  $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
  if (defined('PDO::ATTR_EMULATE_PREPARES')) $db->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);

  // Usuario en sesión
  $user = require_login();
  $apicultor_id = (int)$user['id'];

  // Datos desde el formulario
  $colmena_id = (int)($_POST['colmena_id'] ?? 0); // solo para validar propiedad; no se usará de forma exclusiva
  $temi = (float)($_POST['temp_ext_min'] ?? 0);
  $tema = (float)($_POST['temp_ext_max'] ?? 0);
  $timi = (float)($_POST['temp_int_min'] ?? 0);
  $tima = (float)($_POST['temp_int_max'] ?? 0);
  $hmi  = (float)($_POST['hum_min'] ?? 0);
  $hma  = (float)($_POST['hum_max'] ?? 0);

  if ($colmena_id<=0)                        $resp(['ok'=>false,'error'=>'colmena_id requerido'],400);
  if (!($temi < $tema))                      $resp(['ok'=>false,'error'=>'Temperatura externa inválida'],400);
  if (!($timi < $tima))                      $resp(['ok'=>false,'error'=>'Temperatura interna inválida'],400);
  if (!($hmi  < $hma ))                      $resp(['ok'=>false,'error'=>'Humedad inválida'],400);

  // Verifica que la colmena enviada sea suya (para evitar que alguien te fuerce un user_id con otra colmena)
  $st=$db->prepare("SELECT 1 FROM colmenas WHERE id=? AND apicultor_id=? LIMIT 1");
  $st->execute([$colmena_id, $apicultor_id]);
  if (!$st->fetch()) $resp(['ok'=>false,'error'=>'No autorizado'],403);

  // Obtén TODAS las colmenas del apicultor y aplica el mismo umbral a cada una
  $q = $db->prepare("SELECT id FROM colmenas WHERE apicultor_id=?");
  $q->execute([$apicultor_id]);
  $colmenasIds = $q->fetchAll(PDO::FETCH_COLUMN);
  if (!$colmenasIds) $resp(['ok'=>false,'error'=>'No tienes colmenas'],404);

  // Asegura índice único para el UPSERT
  try { $db->exec("ALTER TABLE umbrales ADD UNIQUE uq_umbrales_owner_colmena (apicultor_id, colmena_id)"); } catch(Throwable $e){ /* ya existe */ }

  $sql = "INSERT INTO umbrales
            (apicultor_id,colmena_id,temp_ext_min,temp_ext_max,temp_int_min,temp_int_max,hum_min,hum_max,created_at,updated_at)
          VALUES
            (:u,:c,:temi,:tema,:timi,:tima,:hmi,:hma,NOW(),NOW())
          ON DUPLICATE KEY UPDATE
            temp_ext_min=VALUES(temp_ext_min),
            temp_ext_max=VALUES(temp_ext_max),
            temp_int_min=VALUES(temp_int_min),
            temp_int_max=VALUES(temp_int_max),
            hum_min=VALUES(hum_min),
            hum_max=VALUES(hum_max),
            updated_at=NOW()";
  $up = $db->prepare($sql);

  $db->beginTransaction();
  $affected = 0;
  foreach ($colmenasIds as $cid) {
    $up->execute([
      ':u'=>$apicultor_id, ':c'=>$cid,
      ':temi'=>$temi, ':tema'=>$tema, ':timi'=>$timi, ':tima'=>$tima, ':hmi'=>$hmi, ':hma'=>$hma
    ]);
    $affected += $up->rowCount(); // 1 insert / 2 update con cambios / 0 update sin cambios
  }
  $db->commit();

  $dbn = $db->query("SELECT DATABASE()")->fetchColumn();
  $resp(['ok'=>true,'affected'=>$affected,'aplicadas_a'=>count($colmenasIds),'db'=>$dbn,'user'=>$apicultor_id]);

} catch(Throwable $e) {
  if ($db->inTransaction()) $db->rollBack();
  $resp(['ok'=>false,'error'=>'Servidor','detail'=>$e->getMessage()],500);
}
