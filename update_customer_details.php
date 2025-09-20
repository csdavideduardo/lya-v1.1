<?php
require 'db_config.php';

$input = json_decode(file_get_contents('php://input'), true);
$sender_id = $input['sender_id'] ?? null;
$details = $input['details'] ?? [];

if (!$sender_id || empty($details)) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Faltan datos.']);
    exit;
}

$allowed_columns = ['customer_name', 'customer_phone', 'customer_email', 'customer_address', 'payment_method'];
$updates = [];
$params = [];
$types = '';
$customer_email = null;

foreach ($details as $key => $value) {
    if (in_array($key, $allowed_columns)) {
        $updates[] = "$key = ?";
        $params[] = $value;
        $types .= 's';
        if ($key === 'customer_email') {
            $customer_email = $value;
        }
    }
}

if (empty($updates)) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'No hay campos válidos.']);
    exit;
}

// 1. Actualizamos la tabla `conversations` como antes
$sql_conv = "UPDATE conversations SET " . implode(', ', $updates) . " WHERE sender_id = ?";
$params_conv = $params;
$types_conv = $types . 's';
$params_conv[] = $sender_id;

$stmt_conv = $conn->prepare($sql_conv);
$stmt_conv->bind_param($types_conv, ...$params_conv);
$stmt_conv->execute();
$stmt_conv->close();

// 2. ¡NUEVO! Actualizamos también la tabla `clients`
if ($customer_email) {
    $client_updates = [
        'name' => $details['customer_name'] ?? null,
        'phone' => $details['customer_phone'] ?? null,
        'address' => $details['customer_address'] ?? null,
    ];
    $client_updates_sql = [];
    $client_params = [];
    $client_types = '';

    foreach ($client_updates as $key => $value) {
        if ($value !== null) {
            $client_updates_sql[] = "$key = ?";
            $client_params[] = $value;
            $client_types .= 's';
        }
    }
    
    if (!empty($client_updates_sql)) {
        $sql_client = "UPDATE clients SET " . implode(', ', $client_updates_sql) . " WHERE email = ?";
        $client_params[] = $customer_email;
        $client_types .= 's';
        
        $stmt_client = $conn->prepare($sql_client);
        $stmt_client->bind_param($client_types, ...$client_params);
        $stmt_client->execute();
        $stmt_client->close();
    }
}

echo json_encode(['status' => 'success', 'message' => 'Detalles actualizados.']);
$conn->close();
?>