<?php
require 'db_config.php';

$sender_id = $_GET['sender_id'] ?? null;

if (!$sender_id) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Falta el ID del remitente.']);
    exit;
}

// Buscamos todos los detalles del cliente guardados en la tabla de conversaciones
$sql = "SELECT 
            customer_name,
            customer_phone,
            customer_email,
            customer_address,
            payment_method
        FROM 
            conversations
        WHERE 
            sender_id = ?
        LIMIT 1";

$stmt = $conn->prepare($sql);
$stmt->bind_param("s", $sender_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result && $result->num_rows > 0) {
    $details = $result->fetch_assoc();
    // Devolvemos solo los campos que no están vacíos
    echo json_encode(array_filter($details));
} else {
    // Si no se encuentra la conversación o no hay datos, devolvemos un objeto vacío
    echo json_encode([]);
}

$stmt->close();
$conn->close();
?>