<?php

require_once __DIR__ . '/wol_lib.php';

/**
 * Web画面用に機器名だけを返す。MACアドレスは含めない。
 */

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    header('Allow: GET');
    wol_respond_json(405, array(
        'ok' => false,
        'error' => 'GETでリクエストしてください。',
    ));
}

try {
    $devices = array();
    foreach (wol_load_devices() as $device) {
        $devices[] = array('hostName' => $device['hostName']);
    }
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
    'devices' => $devices,
));
