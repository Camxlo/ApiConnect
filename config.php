<?php
/**
 * Configuración de Base de Datos para Sistema de Sensores ESP32
 * Ubicación: C:\xampp\htdocs\api\config.php
 */

// Configuración de la base de datos
define('DB_HOST', 'localhost');
define('DB_PORT', '3306');
define('DB_NAME', 'apimonitor');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_CHARSET', 'utf8mb4');

// Configuración de zona horaria
date_default_timezone_set('America/Bogota');

// Configuración de errores (cambiar a false en producción)
define('DEBUG_MODE', true);

// Función para conectar a la base de datos
function getDBConnection() {
    try {
        $dsn = "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET;
        
        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ];
        
        $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        
        return $pdo;
        
    } catch (PDOException $e) {
        if (DEBUG_MODE) {
            error_log("Error de conexión DB: " . $e->getMessage());
        }
        return false;
    }
}

// Función para logging de errores
function logError($message, $file = 'sensor_errors.log') {
    if (DEBUG_MODE) {
        $timestamp = date('Y-m-d H:i:s');
        $log_message = "[{$timestamp}] {$message}\n";
        file_put_contents($file, $log_message, FILE_APPEND | LOCK_EX);
    }
}

// Función para respuesta JSON
function jsonResponse($success, $message, $data = null, $http_code = 200) {
    http_response_code($http_code);
    header('Content-Type: application/json; charset=utf-8');
    
    $response = [
        'success' => $success,
        'message' => $message,
        'timestamp' => date('Y-m-d H:i:s'),
        'data' => $data
    ];
    
    echo json_encode($response, JSON_UNESCAPED_UNICODE);
    exit;
}

// Validar que la base de datos existe
function validateDatabase() {
    $pdo = getDBConnection();
    if (!$pdo) {
        return false;
    }
    
    try {
        // Verificar que la tabla colmenas existe
        $stmt = $pdo->query("SHOW TABLES LIKE 'colmenas'");
        if ($stmt->rowCount() == 0) {
            logError("Tabla 'colmenas' no existe");
            return false;
        }
        
        // Verificar que la tabla lecturas existe
        $stmt = $pdo->query("SHOW TABLES LIKE 'lecturas'");
        if ($stmt->rowCount() == 0) {
            logError("Tabla 'lecturas' no existe");
            return false;
        }
        
        return true;
        
    } catch (Exception $e) {
        logError("Error validando base de datos: " . $e->getMessage());
        return false;
    }
}

?>