<?php
// backend/enfermedades_save.php
declare(strict_types=1);

if (!headers_sent()) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
}

require_once __DIR__ . '/boot.php'; // aquí tienes $db (PDO)

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ====== Detectar ID de usuario (apicultor) ======
$userId = 0;
$rol    = null;

// posibles claves planas
$posiblesClavesId = ['user_id','usuario_id','id_usuario','id'];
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
    ]);
    exit;
}

// ====== Leer cuerpo JSON ======
$raw = file_get_contents('php://input');
$data = json_decode($raw, true);

if (!is_array($data)) {
    http_response_code(400);
    echo json_encode([
        'ok' => false,
        'error' => 'JSON inválido',
    ]);
    exit;
}

$colmenaId       = isset($data['colmena_id']) ? (int)$data['colmena_id'] : 0;
$nombre          = trim((string)($data['nombre'] ?? ''));
$fechaDetectada  = trim((string)($data['fecha_detectada'] ?? ''));
$gravedad        = trim((string)($data['gravedad'] ?? ''));
$descripcion     = trim((string)($data['descripcion'] ?? ''));

// Validaciones básicas
if ($colmenaId <= 0 || $nombre === '' || $fechaDetectada === '' || $gravedad === '') {
    http_response_code(400);
    echo json_encode([
        'ok' => false,
        'error' => 'Faltan campos obligatorios',
    ]);
    exit;
}

if (!in_array($gravedad, ['leve','moderada','grave'], true)) {
    $gravedad = 'leve';
}

try {
    // 1) Verificar que la colmena pertenezca al apicultor logueado
    $stmt = $db->prepare("
        SELECT id
        FROM colmenas
        WHERE id = :cid AND apicultor_id = :uid
        LIMIT 1
    ");
    $stmt->execute([
        ':cid' => $colmenaId,
        ':uid' => $userId,
    ]);

    if (!$stmt->fetch()) {
        http_response_code(403);
        echo json_encode([
            'ok' => false,
            'error' => 'La colmena no pertenece a este usuario',
        ]);
        exit;
    }

    // 2) Insertar la enfermedad (incluyendo created_by)
    $ins = $db->prepare("
        INSERT INTO enfermedades (
            colmena_id,
            nombre,
            fecha_detectada,
            gravedad,
            descripcion,
            created_by
        ) VALUES (
            :cid,
            :nom,
            :fec,
            :gra,
            :des,
            :uid
        )
    ");
    $ins->execute([
        ':cid' => $colmenaId,
        ':nom' => $nombre,
        ':fec' => $fechaDetectada,
        ':gra' => $gravedad,
        ':des' => $descripcion !== '' ? $descripcion : null,
        ':uid' => $userId,
    ]);

    echo json_encode([
        'ok'  => true,
        'id'  => (int)$db->lastInsertId(),
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'ok'    => false,
        'error' => 'Error al guardar enfermedad',
        // mientras desarrollas, puedes descomentar la línea de abajo para ver el detalle exacto:
        // 'detail' => $e->getMessage(),
    ]);
}
