<?php
require 'db_config.php';

$input = json_decode(file_get_contents('php://input'), true);
$sender_id = $input['sender_id'] ?? null;
$product_id = $input['product_id'] ?? null;
$action = $input['action'] ?? null; // 'increase' o 'decrease'

if (!$sender_id || !$product_id || !$action) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Faltan datos.']);
    exit;
}

// 1. Obtener el ID de la conversación
$stmt_conv = $conn->prepare("SELECT id FROM conversations WHERE sender_id = ?");
$stmt_conv->bind_param("s", $sender_id);
$stmt_conv->execute();
$result_conv = $result_conv = $stmt_conv->get_result();
if ($result_conv->num_rows === 0) {
    http_response_code(404);
    echo json_encode(['status' => 'error', 'message' => 'Conversación no encontrada.']);
    exit;
}
$conversation = $result_conv->fetch_assoc();
$conversation_id = $conversation['id'];
$stmt_conv->close();

$conn->begin_transaction();

try {
    if ($action === 'increase') {
        // --- LÓGICA CORREGIDA ---
        // Primero, obtenemos el precio actual del producto
        $product_res = $conn->query("SELECT price, stock FROM products WHERE id = $product_id FOR UPDATE");
        if ($product_res->num_rows === 0) {
            throw new Exception('Producto no encontrado.');
        }
        $product = $product_res->fetch_assoc();
        if ($product['stock'] <= 0) {
            throw new Exception('No hay stock disponible.');
        }

        // Ahora sí, añadimos la nueva fila con el precio
        $stmt_add = $conn->prepare("INSERT INTO chat_products (conversation_id, product_id, quantity, price_at_sale) VALUES (?, ?, 1, ?)");
        $stmt_add->bind_param("iid", $conversation_id, $product_id, $product['price']);
        if (!$stmt_add->execute()) {
            throw new Exception('Error al añadir al carrito.');
        }
        $stmt_add->close();
        
        // Y actualizamos el stock del producto
        $conn->query("UPDATE products SET stock = stock - 1, units_sold = units_sold + 1 WHERE id = $product_id");
        echo json_encode(['status' => 'success', 'message' => 'Cantidad aumentada.']);

    } elseif ($action === 'decrease') {
        // Para DISMINUIR, buscamos el ID de una de las filas de este producto para borrarla
        $stmt_find = $conn->prepare("SELECT id FROM chat_products WHERE conversation_id = ? AND product_id = ? LIMIT 1");
        $stmt_find->bind_param("ii", $conversation_id, $product_id);
        $stmt_find->execute();
        $result_find = $stmt_find->get_result();

        if ($result_find->num_rows > 0) {
            $row_to_delete = $result_find->fetch_assoc();
            $chat_product_id = $row_to_delete['id'];
            
            $stmt_delete = $conn->prepare("DELETE FROM chat_products WHERE id = ?");
            $stmt_delete->bind_param("i", $chat_product_id);
            if(!$stmt_delete->execute()){
                 throw new Exception('Error al disminuir del carrito.');
            }
            $stmt_delete->close();

            // Y devolvemos el stock al producto
            $conn->query("UPDATE products SET stock = stock + 1, units_sold = units_sold - 1 WHERE id = $product_id");
            echo json_encode(['status' => 'success', 'message' => 'Cantidad disminuida.']);
        } else {
            throw new Exception('No se encontró el producto para disminuir.');
        }
        $stmt_find->close();
    }
    
    $conn->commit();

} catch (Exception $e) {
    $conn->rollback();
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}

$conn->close();
?>