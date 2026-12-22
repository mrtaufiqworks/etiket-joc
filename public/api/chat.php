<?php
require __DIR__ . '/../../app/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_out(['ok' => false, 'ralat' => 'Kaedah tidak dibenarkan.'], 405);
csrf_check();

$in = json_decode((string)file_get_contents('php://input'), true) ?: [];
try {
    $chat = chat_sesi((string)($_SESSION['chat_token'] ?? ''));
    $_SESSION['chat_token'] = $chat['token'];
    $r = jawab_chat($chat, (string)($in['mesej'] ?? ''));
    json_out(['ok' => true] + $r);
} catch (RuntimeException $e) {
    json_out(['ok' => false, 'ralat' => $e->getMessage()]);
} catch (Throwable $e) {
    error_log('chat: ' . $e);
    json_out(['ok' => false, 'ralat' => 'Maaf, berlaku ralat. Sila cuba lagi.'], 500);
}
