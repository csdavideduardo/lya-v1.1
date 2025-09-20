<?php
require 'db_config.php';

$input = json_decode(file_get_contents('php://input'), true);
$sender_id = $input['sender_id'] ?? null;
$product_id = $input['product_id'] ?? null;

if (!$sender_id || !$product_id) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Faltan datos.']);
    exit;
}

// 1. Obtener el ID de la conversación
$stmt_conv = $conn->prepare("SELECT id FROM conversations WHERE sender_id = ?");
$stmt_conv->bind_param("s", $sender_id);
$stmt_conv->execute();
$result_conv = $stmt_conv->get_result();
if ($result_conv->num_rows === 0) {
    http_response_code(404);
    echo json_encode(['status' => 'error', 'message' => 'Conversación no encontrada.']);
    exit;
}
$conversation = $result_conv->fetch_assoc();
$conversation_id = $conversation['id'];
$stmt_conv->close();

// 2. Contar cuántas unidades se van a eliminar para devolver el stock
$stmt_count = $conn->prepare("SELECT COUNT(*) as quantity FROM chat_products WHERE conversation_id = ? AND product_id = ?");
$stmt_count->bind_param("ii", $conversation_id, $product_id);
$stmt_count->execute();
$result_count = $stmt_count->get_result();
$quantity_to_return = $result_count->fetch_assoc()['quantity'];
$stmt_count->close();

// 3. Eliminar todas las filas de este producto del carrito
$stmt_delete = $conn->prepare("DELETE FROM chat_products WHERE conversation_id = ? AND product_id = ?");
$stmt_delete->bind_param("ii", $conversation_id, $product_id);

if ($stmt_delete->execute()) {
    // 4. Devolver todo el stock y restar las unidades vendidas
    if ($quantity_to_return > 0) {
        $conn->query("UPDATE products SET stock = stock + $quantity_to_return, units_sold = units_sold - $quantity_to_return WHERE id = $product_id");
    }
    echo json_encode(['status' => 'success', 'message' => 'Producto eliminado del carrito.']);
} else {
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'Error al eliminar el producto.']);
}

$stmt_delete->close();
$conn->close();
?>