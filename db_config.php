<?php

session_start();

header("Access-Control-Allow-Origin: *"); // Permite peticiones de cualquier origen (GitHub Pages)
header("Access-Control-Allow-Credentials: true");
header("Content-Type: application/json; charset=UTF-8");

$servername = "localhost";
$username = "root"; // Usuario por defecto en XAMPP
$password = "";     // Contraseña por defecto en XAMPP
$dbname = "lya_db";

// Crear conexión
$conn = new mysqli($servername, $username, $password, $dbname);

// Verificar conexión
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Asegurar que la conexión use UTF-8
$conn->set_charset("utf8mb4");
?>