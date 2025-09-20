<?php
require 'db_config.php';
date_default_timezone_set('America/Guatemala');

// El token se pasará en la URL: .../webhook.php?token=ABC123XYZ
$token = $_GET['token'] ?? null;

if (!$token) {
    http_response_code(400); // Bad Request
    exit('Token no proporcionado.');
}

// Buscamos a qué empresa le pertenece este token
$stmt_company = $conn->prepare("SELECT id FROM companies WHERE webhook_token = ?");
$stmt_company->bind_param("s", $token);
$stmt_company->execute();
$result_company = $stmt_company->get_result();
if ($result_company->num_rows === 0) {
    http_response_code(403); // Forbidden
    exit('Token inválido.');
}
$company_id = $result_company->fetch_assoc()['id'];
$stmt_company->close();

// De aquí en adelante, la lógica es la misma pero siempre añadimos el $company_id

// ... (El código de la función extract_customer_details se queda igual) ...

// --- LÓGICA PRINCIPAL DEL WEBHOOK ---
$json = file_get_contents('php://input');
$data = json_decode($json, true);

if ($data && isset($data['sender_id'])) {
    $sender_id = $data['sender_id'];
    $sender_name = $data['sender_name'] ?? 'Usuario Instagram';
    
    // Obtenemos o creamos la conversación, AHORA con company_id
    $stmt_conv = $conn->prepare("SELECT id FROM conversations WHERE sender_id = ? AND company_id = ?");
    $stmt_conv->bind_param("si", $sender_id, $company_id);
    $stmt_conv->execute();
    $result = $stmt_conv->get_result();
    if ($result->num_rows > 0) {
        $row = $result->fetch_assoc();
        $conversation_id = $row['id'];
        $stmt_update = $conn->prepare("UPDATE conversations SET last_updated = NOW(), last_message_from_user = TRUE WHERE id = ?");
        $stmt_update->bind_param("i", $conversation_id);
        $stmt_update->execute();
        $stmt_update->close();
    } else {
        // Al crear, asignamos el company_id
        $stmt_insert = $conn->prepare("INSERT INTO conversations (company_id, sender_id, sender_name) VALUES (?, ?, ?)");
        $stmt_insert->bind_param("iss", $company_id, $sender_id, $sender_name);
        $stmt_insert->execute();
        $conversation_id = $stmt_insert->insert_id;
        $stmt_insert->close();
    }

    // ... (El resto de tu lógica para extraer detalles y guardar el mensaje se queda igual) ...
}
// ...
$conn->close();
?>