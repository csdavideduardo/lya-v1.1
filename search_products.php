<?php
require 'db_config.php';

$term = $_GET['term'] ?? '';

if (strlen($term) < 2) {
    echo json_encode([]); // No buscar si el término es muy corto
    exit;
}

$search_term = "%" . $term . "%";

// Buscamos en nombre, SKU y categoría
$sql = "SELECT id, sku, name, price, stock, image_url, category 
        FROM products 
        WHERE name LIKE ? OR sku LIKE ? OR category LIKE ?";
        
$stmt = $conn->prepare($sql);
$stmt->bind_param("sss", $search_term, $search_term, $search_term);
$stmt->execute();
$result = $stmt->get_result();
$products = [];

if ($result) {
    while($row = $result->fetch_assoc()) {
        $products[] = $row;
    }
}

$stmt->close();
echo json_encode($products);
$conn->close();
?>