<?php
require 'db_config.php';

$input = json_decode(file_get_contents('php://input'), true);
$product_id = $input['product_id'] ?? null;
$sender_id = $input['sender_id'] ?? null;

if (!$product_id || !$sender_id) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Faltan datos del producto o de la conversación.']);
    exit;
}

// Iniciar transacción para asegurar la integridad de los datos
$conn->begin_transaction();

try {
    // 1. Obtener el ID de la conversación
    $stmt_conv = $conn->prepare("SELECT id FROM conversations WHERE sender_id = ?");
    $stmt_conv->bind_param("s", $sender_id);
    $stmt_conv->execute();
    $result_conv = $stmt_conv->get_result();
    if ($result_conv->num_rows === 0) {
        throw new Exception('Conversación no encontrada.');
    }
    $conversation = $result_conv->fetch_assoc();
    $conversation_id = $conversation['id'];
    $stmt_conv->close();

    // 2. Obtener los datos del producto y bloquear la fila para evitar que dos personas compren a la vez
    $stmt_prod = $conn->prepare("SELECT price, stock FROM products WHERE id = ? FOR UPDATE");
    $stmt_prod->bind_param("i", $product_id);
    $stmt_prod->execute();
    $result_prod = $stmt_prod->get_result();
    if ($result_prod->num_rows === 0) {
        throw new Exception('Producto no encontrado.');
    }
    $product = $result_prod->fetch_assoc();
    $stmt_prod->close();

    // 3. Verificar si hay stock
    if ($product['stock'] <= 0) {
        throw new Exception('No hay stock disponible para este producto.');
    }

    // 4. Añadir el producto al carrito del chat
    $stmt_add = $conn->prepare("INSERT INTO chat_products (conversation_id, product_id, quantity, price_at_sale) VALUES (?, ?, 1, ?)");
    $stmt_add->bind_param("iid", $conversation_id, $product_id, $product['price']);
    if (!$stmt_add->execute()) {
        throw new Exception('Error al añadir el producto al carrito.');
    }
    $stmt_add->close();

    // 5. Actualizar el inventario (restar stock, sumar vendidos)
    $stmt_update = $conn->prepare("UPDATE products SET stock = stock - 1, units_sold = units_sold + 1 WHERE id = ?");
    $stmt_update->bind_param("i", $product_id);
    if (!$stmt_update->execute()) {
        throw new Exception('Error al actualizar el inventario.');
    }
    $stmt_update->close();

    // Si todo salió bien, confirmamos los cambios
    $conn->commit();
    echo json_encode(['status' => 'success', 'message' => '¡Producto añadido al chat y stock actualizado!']);

} catch (Exception $e) {
    // Si algo falló, revertimos todos los cambios
    $conn->rollback();
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}

$conn->close();
?>