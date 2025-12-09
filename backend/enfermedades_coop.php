<?php
// backend/enfermedades_coop.php
declare(strict_types=1);

if (!headers_sent()) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
}

require_once __DIR__ . '/boot.php'; // $db (PDO)

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ====== Detectar ID de usuario logueado ======
$userId = 0;
$rolSesion = null;

// claves planas típicas
foreach (['user_id','usuario_id','id_usuario','id'] as $k) {
    if (!empty($_SESSION[$k])) {
        $userId = (int)$_SESSION[$k];
        break;
    }
}

// estructuras tipo $_SESSION['user'] o $_SESSION['usuario']
if ($userId <= 0) {
    if (!empty($_SESSION['user']['id'])) {
        $userId = (int)$_SESSION['user']['id'];
        $rolSesion = $_SESSION['user']['rol'] ?? ($_SESSION['user']['role'] ?? null);
    } elseif (!empty($_SESSION['usuario']['id'])) {
        $userId = (int)$_SESSION['usuario']['id'];
        $rolSesion = $_SESSION['usuario']['rol'] ?? ($_SESSION['usuario']['role'] ?? null);
    }
}

// rol plano en sesión (si lo tienes)
if ($rolSesion === null && !empty($_SESSION['rol'])) {
    $rolSesion = $_SESSION['rol'];
} elseif ($rolSesion === null && !empty($_SESSION['role'])) {
    $rolSesion = $_SESSION['role'];
}

if ($userId <= 0) {
    http_response_code(401);
    echo json_encode([
        'ok' => false,
        'error' => 'NO_SESSION',
    ]);
    exit;
}

try {
    // 1) Verificar rol y obtener cooperativa_id desde la BD
    $stmt = $db->prepare("
        SELECT rol, cooperativa_id
        FROM usuarios
        WHERE id = :id
        LIMIT 1
    ");
    $stmt->execute([':id' => $userId]);
    $usuario = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$usuario) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'Usuario no encontrado']);
        exit;
    }

    $rolDb   = $usuario['rol'];
    $coopId  = (int)($usuario['cooperativa_id'] ?? 0);

    // Permitimos rol cooperativa o admin para revisar
    if ($rolDb !== 'cooperativa' && $rolDb !== 'admin') {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'Rol no autorizado']);
        exit;
    }

    if ($coopId <= 0) {
        // No tiene cooperativa asignada → lista vacía
        echo json_encode(['ok' => true, 'data' => []]);
        exit;
    }

    // 2) Traer enfermedades de TODOS los apicultores de esta cooperativa
    $q = $db->prepare("
        SELECT
            u.id           AS apicultor_id,
            u.nombre       AS apicultor,
            c.id           AS colmena_id,
            c.nombre       AS colmena,
            c.codigo       AS colmena_codigo,
            e.nombre       AS enf_nombre,
            e.fecha_detectada,
            e.gravedad,
            e.descripcion
        FROM enfermedades e
        INNER JOIN colmenas c   ON c.id = e.colmena_id
        INNER JOIN usuarios u   ON u.id = c.apicultor_id
        WHERE u.cooperativa_id = :coop
        ORDER BY u.nombre ASC, e.fecha_detectada DESC, e.id DESC
    ");
    $q->execute([':coop' => $coopId]);
    $rows = $q->fetchAll(PDO::FETCH_ASSOC);

    // 3) Agrupar por apicultor como espera el front
    $grupos = [];
    foreach ($rows as $r) {
        $key = $r['apicultor'];
        if (!isset($grupos[$key])) {
            $grupos[$key] = [
                'apicultor'    => $r['apicultor'],
                'apicultor_id' => (int)$r['apicultor_id'],
                'registros'    => [],
            ];
        }

        $grupos[$key]['registros'][] = [
            'colmena_id'     => (int)$r['colmena_id'],
            'colmena'        => $r['colmena'],
            'colmena_codigo' => $r['colmena_codigo'],
            'nombre'         => $r['enf_nombre'],
            'fecha'          => $r['fecha_detectada'],
            'gravedad'       => $r['gravedad'],
            'descripcion'    => $r['descripcion'],
        ];
    }

    echo json_encode([
        'ok'   => true,
        'data' => array_values($grupos),
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'ok'    => false,
        'error' => 'Error al obtener enfermedades de la cooperativa',
        // mientras desarrollas, si quieres ver el detalle:
        // 'detail' => $e->getMessage(),
    ]);
}
