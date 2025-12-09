<?php
// backend/enfermedades_mias.php
declare(strict_types=1);

if (!headers_sent()) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
}

require_once __DIR__ . '/boot.php'; // $db (PDO)

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ====== Detectar ID de usuario de forma robusta ======
$userId = 0;
$rol    = null;

// posibles claves planas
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

// rol plano (si existe)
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
        'session_keys' => array_keys($_SESSION), // para depurar si hace falta
    ]);
    exit;
}

// ⚠️ cuando ya sepas el nombre exacto del rol, puedes volver a exigirlo
// if ($rol !== 'apicultor' && $rol !== 'admin') {
//     http_response_code(403);
//     echo json_encode(['ok' => false, 'error' => 'No autorizado (rol)']);
//     exit;
// }

try {
    $stmt = $db->prepare("
        SELECT
            e.id,
            e.colmena_id,
            c.nombre AS colmena_nombre,
            c.codigo AS colmena_codigo,
            e.nombre,
            e.fecha_detectada,
            e.gravedad,
            e.descripcion,
            e.created_at
        FROM enfermedades e
        INNER JOIN colmenas c ON c.id = e.colmena_id
        WHERE c.apicultor_id = :uid
        ORDER BY e.fecha_detectada DESC, e.id DESC
    ");
    $stmt->execute([':uid' => $userId]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode([
        'ok'   => true,
        'data' => $rows,
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'ok'    => false,
        'error' => 'Error al listar enfermedades',
        'detail'=> $e->getMessage(),
    ]);
}
