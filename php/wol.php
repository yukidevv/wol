<?php

require_once __DIR__ . '/wol_lib.php';

header('Content-Type: text/html; charset=utf-8');

function wol_show_message($status, $message)
{
    http_response_code($status);
    echo '<p>' . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . '</p>';
    echo '<p><a href="../index.html">戻る</a></p>';
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    wol_show_message(405, 'POSTでリクエストしてください。');
}

$device = $_POST['device'] ?? null;
if (!is_string($device) || trim($device) === '') {
    wol_show_message(400, '機器名が必要です。');
}
$device = trim($device);

try {
    wol_wake_device($device);
} catch (WolException $e) {
    wol_show_message($e->status(), $e->getMessage());
} catch (Throwable $e) {
    wol_show_message(500, 'サーバ内部でエラーが発生しました。');
}

wol_show_message(200, $device . 'へマジックパケットを送信しました。');
