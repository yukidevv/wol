<?php

require_once __DIR__ . '/wol_lib.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    wol_respond_json(405, array(
        'ok' => false,
        'error' => 'POSTでリクエストしてください。',
    ));
}

$raw = file_get_contents('php://input');
if ($raw === false || trim($raw) === '') {
    wol_respond_json(400, array(
        'ok' => false,
        'error' => 'JSONのリクエストボディが必要です。',
    ));
}

$body = json_decode($raw, true);
if (json_last_error() !== JSON_ERROR_NONE || !is_array($body)) {
    wol_respond_json(400, array(
        'ok' => false,
        'error' => 'リクエストボディが不正なJSONです。',
    ));
}

if (array_key_exists('mac', $body)) {
    wol_respond_json(400, array(
        'ok' => false,
        'error' => 'MACアドレスは受け付けません。機器名を指定してください。',
    ));
}

if (
    !isset($body['device'])
    || !is_string($body['device'])
    || trim($body['device']) === ''
) {
    wol_respond_json(400, array(
        'ok' => false,
        'error' => '機器名（device）が必要です。',
    ));
}

$device = trim($body['device']);

try {
    wol_wake_device($device);
} catch (WolException $e) {
    wol_respond_json($e->status(), array(
        'ok' => false,
        'error' => $e->getMessage(),
    ));
} catch (Throwable $e) {
    wol_respond_json(500, array(
        'ok' => false,
        'error' => 'サーバ内部でエラーが発生しました。',
    ));
}

wol_respond_json(200, array(
    'ok' => true,
    'device' => $device,
    'message' => 'マジックパケットを送信しました。',
));
