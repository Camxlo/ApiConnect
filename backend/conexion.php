<?php
// =============================================================
// ARCHIVO: conexion.php
// Conexión a la base de datos MySQL local (XAMPP)
// =============================================================

$servername = "localhost";   // Servidor local
$username   = "root";        // Usuario por defecto de XAMPP
$password   = "";            // Sin contraseña por defecto
$dbname     = "apimonitor";  // Nombre de la base de datos

// Crear conexión
$conn = new mysqli($servername, $username, $password, $dbname);

// Verificar conexión
if ($conn->connect_error) {
    die("Error de conexión: " . $conn->connect_error);
}

$conn->set_charset("utf8mb4");
?>
