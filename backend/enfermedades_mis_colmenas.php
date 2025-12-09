<?php
// backend/enfermedades_mis_colmenas.php
declare(strict_types=1);

if (!headers_sent()) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
}

require_once __DIR__ . '/boot.php'; // $db (PDO)

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ====== Detectar ID de usuario de forma "robusta" ======
$userId = 0;
$rol    = null;

// posibles nombres que puedes estar usando en tu login
$posiblesClavesId = ['user_id', 'usuario_id', 'id_usuario', 'id'];
foreach ($posiblesClavesId as $k) {
    if (!empty($_SESSION[$k])) {
        $userId = (int)$_SESSION[$k];
        break;
    }
}

// estructuras tipo $_SESSION['user'] o $_SESSION['usuario']
if ($userId <= 0) {
    if (!empty($_SESSION['user']['id'])) {
        $userId = (int)$_SESSION['user']['id'];
        $rol    = $_SESSION['user']['rol'] ?? ($_SESSION['user']['role'] ?? null);
    } elseif (!empty($_SESSION['usuario']['id'])) {
        $userId = (int)$_SESSION['usuario']['id'];
        $rol    = $_SESSION['usuario']['rol'] ?? ($_SESSION['usuario']['role'] ?? null);
    }
}

// rol plano
if ($rol === null && !empty($_SESSION['rol'])) {
    $rol = $_SESSION['rol'];
} elseif ($rol === null && !empty($_SESSION['role'])) {
    $rol = $_SESSION['role'];
}

if ($userId <= 0) {
    http_response_code(401);
    echo json_encode([
        'ok' => false,
        'error' => 'NO_SESSION',
        'session_dump_keys' => array_keys($_SESSION), // te ayuda a ver qué hay
    ]);
    exit;
}

// ⚠️ si quieres ser estricto, descomenta esto cuando ya sepas el nombre del rol
// if ($rol !== 'apicultor' && $rol !== 'admin') {
//     http_response_code(403);
//     echo json_encode(['ok' => false, 'error' => 'No autorizado (rol)']);
//     exit;
// }

try {
    $stmt = $db->prepare("
        SELECT id, nombre, codigo
        FROM colmenas
        WHERE apicultor_id = :uid
        ORDER BY nombre ASC
    ");
    $stmt->execute([':uid' => $userId]);
    $colmenas = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode([
        'ok'   => true,
        'data' => $colmenas,
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'ok'    => false,
        'error' => 'Error al obtener colmenas',
        'detail'=> $e->getMessage(),
    ]);
}
