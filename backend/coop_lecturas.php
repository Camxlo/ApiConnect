<?php
// backend/coop_lecturas.php
declare(strict_types=1);

require __DIR__ . '/boot.php';

header('Content-Type: application/json; charset=utf-8');

// 1) Usuario autenticado (usa require_login() de boot.php)
$user = require_login();  // devuelve ['id','nombre','email','rol','role','cooperativa_id',...]

// 2) Verificar que sea cooperativa
$role = strtolower((string)($user['role'] ?? $user['rol'] ?? ''));

if ($role !== 'cooperativa') {
    http_response_code(403);
    echo json_encode([
        'ok'      => false,
        'error'   => 'No autorizado',
        'message' => 'Solo usuarios con rol cooperativa pueden acceder a este recurso',
        'role'    => $role,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$coopId = (int)($user['cooperativa_id'] ?? 0);
if ($coopId <= 0) {
    http_response_code(403);
    echo json_encode([
        'ok'      => false,
        'error'   => 'Cooperativa no asociada',
        'message' => 'El usuario cooperativa no tiene cooperativa_id asociado',
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// 3) Conexión PDO creada en boot.php
// boot.php crea $db y también lo usa como $GLOBALS['db']
$db = $GLOBALS['db'] ?? ($db ?? null);
if (!$db instanceof PDO) {
    http_response_code(500);
    echo json_encode([
        'ok'    => false,
        'error' => 'DB',
        'msg'   => 'Conexión PDO no disponible en $db',
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// 4) Query: lecturas de colmenas cuyos apicultores pertenecen a ESTA cooperativa
$sql = "
    SELECT 
        a.nombre AS apicultor,
        c.nombre AS colmena,
        l.temperatura_interna     AS ti,
        l.temperatura_externa     AS te,
        l.humedad                 AS hum,
        l.co2_level               AS co2,
        DATE(l.timestamp_lectura) AS fecha,
        TIME(l.timestamp_lectura) AS hora
    FROM usuarios a
    JOIN colmenas c ON c.apicultor_id = a.id
    JOIN lecturas l ON l.colmena_id   = c.id
    WHERE a.rol = 'apicultor'
      AND a.cooperativa_id = :coop_id
    ORDER BY l.timestamp_lectura DESC
    LIMIT 2000
";

$stmt = $db->prepare($sql);
$stmt->execute([':coop_id' => $coopId]);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

// 5) Respuesta JSON
echo json_encode($rows, JSON_UNESCAPED_UNICODE);
