<?php

require 'db_config.php';
date_default_timezone_set('America/Guatemala');

$sender_id = $_GET['sender_id'] ?? null;
if (!$sender_id) {
  http_response_code(400);
  echo json_encode(["status"=>"error","message"=>"Sender ID is required."]);
  exit;
}

$stmt_conv = $conn->prepare("SELECT id FROM conversations WHERE sender_id = ?");
$stmt_conv->bind_param("s", $sender_id);
$stmt_conv->execute();
$result_conv = $stmt_conv->get_result();
$conversation = $result_conv->fetch_assoc();
$stmt_conv->close();

$messages = [];

if ($conversation) {
  $conversation_id = $conversation['id'];

  $sql = "SELECT id, message_text, is_from_user, timestamp, message_type, media_url
        FROM messages
        WHERE conversation_id = ?
        ORDER BY timestamp ASC, id ASC";

  $stmt_msg = $conn->prepare($sql);
  $stmt_msg->bind_param("i", $conversation_id);
  $stmt_msg->execute();
  $res = $stmt_msg->get_result();

  while ($row = $res->fetch_assoc()) {
    $messages[] = $row;
  }
  $stmt_msg->close();

  usort($messages, function($a, $b) {
    $timeA = strtotime($a['timestamp']);
    $timeB = strtotime($b['timestamp']);
    if ($timeA == $timeB) {
        return $a['id'] - $b['id'];
    }
    return $timeA - $timeB;
  });
}

$conn->close();
echo json_encode($messages);

?>