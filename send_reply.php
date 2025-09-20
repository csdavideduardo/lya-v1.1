<?php
require 'db_config.php';
date_default_timezone_set('America/Guatemala');
header('Content-Type: application/json; charset=UTF-8');

// ... (Pega aquí tu bloque de constantes y la función mc_call() que ya tienes) ...
// ======= CONFIGURA AQUÍ =======
const MANYCHAT_TOKEN    = '1809711:795ee87ed80e00b33f81a314f15c699e'; // Tu token de ManyChat
const TEXT_FLOW_NS      = 'content20250917022305_417217';       // El ID de tu flujo de texto de Instagram
const TEXT_CUF_NAME     = 'LYA_Respuesta_Temporal';             // El nombre de tu CUF de texto de Instagram
const IMAGE_FLOW_NS     = 'content20250918020856_838572'; // El ID de tu flujo de imagen de Instagram
const IMAGE_CUF_NAME    = 'imagen_portada';                // El nombre de tu CUF de imagen de Instagram

// ==============================

function mc_call(string $endpoint, array $payload): array {
    $ch = curl_init("https://api.manychat.com/fb/$endpoint");
    curl_setopt_array($ch, [ CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . MANYCHAT_TOKEN], CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE), CURLOPT_TIMEOUT => 20 ]);
    $raw = curl_exec($ch);
    $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return json_decode($raw, true) ?: ['status' => 'error', 'raw' => $raw, 'http_code' => $http];
}

$input = json_decode(file_get_contents('php://input'), true);
if (!$input || !isset($input['sender_id'], $input['message_type'])) {
    http_response_code(400);
    echo json_encode(['status'=>'error','message'=>'sender_id y message_type son requeridos']);
    exit;
}

$subscriber_id = (int)$input['sender_id'];
$message_type  = $input['message_type'];
$now = date('Y-m-d H:i:s');

$stmt_conv = $conn->prepare("SELECT id FROM conversations WHERE sender_id = ?");
$stmt_conv->bind_param("s", $subscriber_id);
$stmt_conv->execute();
$stmt_conv->bind_result($conversation_id);
$stmt_conv->fetch();
$stmt_conv->close();

if (!$conversation_id) {
    http_response_code(404);
    echo json_encode(['status'=>'error','message'=>'Conversation not found']);
    exit;
}

// Cuando nosotros respondemos, marcamos la conversación como "Atendida" (FALSE)
$stmt_update = $conn->prepare("UPDATE conversations SET last_message_from_user = FALSE WHERE id = ?");
$stmt_update->bind_param("i", $conversation_id);
$stmt_update->execute();
$stmt_update->close();

$message_text = $message_type === 'text' ? ($input['reply_text'] ?? '') : '[Imagen]';
$media_url    = $message_type === 'image' ? ($input['media_url'] ?? null) : null;

$stmt_msg = $conn->prepare("INSERT INTO messages (conversation_id, message_text, is_from_user, timestamp, message_type, media_url) VALUES (?, ?, 0, ?, ?, ?)");
$stmt_msg->bind_param("issss", $conversation_id, $message_text, $now, $message_type, $media_url);
$stmt_msg->execute();
$stmt_msg->close();

if ($message_type === 'image') {
    $set = mc_call('subscriber/setCustomFieldByName', ['subscriber_id' => $subscriber_id, 'field_name' => IMAGE_CUF_NAME, 'field_value' => $media_url]);
    if (($set['status'] ?? '') !== 'success') { http_response_code(502); echo json_encode(['status'=>'error','message'=>'Failed to set image CUF','details'=>$set]); exit; }
    $send = mc_call('sending/sendFlow', ['subscriber_id' => $subscriber_id, 'flow_ns' => IMAGE_FLOW_NS]);
} else {
    $set = mc_call('subscriber/setCustomFieldByName', ['subscriber_id' => $subscriber_id, 'field_name' => TEXT_CUF_NAME, 'field_value' => $message_text]);
    if (($set['status'] ?? '') !== 'success') { http_response_code(502); echo json_encode(['status'=>'error','message'=>'Failed to set text CUF','details'=>$set]); exit; }
    $send = mc_call('sending/sendFlow', ['subscriber_id' => $subscriber_id, 'flow_ns' => TEXT_FLOW_NS]);
}

if (($send['status'] ?? '') !== 'success') {
    http_response_code(502);
    echo json_encode(['status'=>'error','message'=>'Failed to send flow','details'=>$send]);
    exit;
}

echo json_encode(['status'=>'success','message'=>'Flow triggered and message saved.']);
$conn->close();
?>