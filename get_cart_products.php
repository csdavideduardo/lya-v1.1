<?php
require 'db_config.php';

// Leemos el sender_id que nos enviará el frontend
$sender_id = $_GET['sender_id'] ?? null;

if (!$sender_id) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Falta el ID del remitente.']);
    exit;
}

// 1. Buscamos el ID de la conversación basado en el sender_id
$stmt_conv = $conn->prepare("SELECT id FROM conversations WHERE sender_id = ?");
$stmt_conv->bind_param("s", $sender_id);
$stmt_conv->execute();
$result_conv = $stmt_conv->get_result();

if ($result_conv->num_rows === 0) {
    echo json_encode([]); // Si no hay conversación, devolvemos un carrito vacío
    exit;
}
$conversation = $result_conv->fetch_assoc();
$conversation_id = $conversation['id'];
$stmt_conv->close();

// 2. Buscamos los productos en el carrito para esa conversación
// Agrupamos por producto para contar las cantidades
$sql = "SELECT 
            p.id,
            p.name,
            p.price,
            p.image_url,
            COUNT(cp.product_id) as quantity
        FROM 
            chat_products cp
        JOIN 
            products p ON cp.product_id = p.id
        WHERE 
            cp.conversation_id = ?
        GROUP BY
            p.id, p.name, p.price, p.image_url
        ORDER BY
            MIN(cp.added_at) ASC"; // Ordenamos por el primer producto añadido

$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $conversation_id);
$stmt->execute();
$result = $stmt->get_result();
$cart_products = [];

if ($result) {
    while($row = $result->fetch_assoc()) {
        $cart_products[] = $row;
    }
}

$stmt->close();
echo json_encode($cart_products);
$conn->close();
?>