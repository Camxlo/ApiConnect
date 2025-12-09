<?php
require __DIR__.'/db_config.php';

$nombre = 'Admin';
$email  = 'admin@demo.com';
$pass   = '123456'; // cámbialo luego
$hash   = password_hash($pass, PASSWORD_DEFAULT);
$rol    = 'admin';

$stmt = $mysqli->prepare("INSERT INTO usuarios (nombre, email, password_hash, rol) VALUES (?,?,?,?)");
$stmt->bind_param('ssss', $nombre, $email, $hash, $rol);
$stmt->execute();

echo "Usuario creado: $email\n";
