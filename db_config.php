<?php
$DB_HOST = "127.0.0.1";
$DB_PORT = 3306;
$DB_NAME = "apimonitor";
$DB_USER = "root";
$DB_PASS = "";  // <-- vacío

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT); // opcional: errores claros

$mysqli = new mysqli($DB_HOST, $DB_USER, $DB_PASS, $DB_NAME, $DB_PORT);
$mysqli->set_charset("utf8mb4");
