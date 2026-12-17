<?php

/**
 * Web画面とAPIで共通に使うWake-on-LAN処理。
 *
 * 機器のMACアドレスはサーバ側の data/mac.json からのみ読み、
 * リクエストでは機器名だけを受け付ける。
 */

class WolException extends RuntimeException
{
    private $status;

    public function __construct($status, $message)
    {
        parent::__construct($message);
        $this->status = $status;
    }

    public function status()
    {
        return $this->status;
    }
}

function wol_env($name, $default)
{
    $value = getenv($name);
    if ($value === false || $value === '') {
        return $default;
    }
    return $value;
}

function wol_respond_json($status, $payload)
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

function wol_is_valid_mac($mac)
{
    return is_string($mac)
        && preg_match('/\A[0-9a-fA-F]{2}(?::[0-9a-fA-F]{2}){5}\z/', $mac) === 1;
}

/**
 * data/mac.json を読み、書式を検証して機器一覧を返す。
 * テスト時だけ WOL_MAC_JSON で別のファイルを指定できる。
 */
function wol_load_devices()
{
    $path = wol_env('WOL_MAC_JSON', __DIR__ . '/../data/mac.json');
    $contents = @file_get_contents($path);
    if ($contents === false) {
        throw new WolException(500, '機器一覧を読み込めません。');
    }

    $data = json_decode($contents, true);
    if (
        json_last_error() !== JSON_ERROR_NONE
        || !is_array($data)
        || !isset($data['devices'])
        || !is_array($data['devices'])
    ) {
        throw new WolException(500, '機器一覧の書式が不正です。');
    }

    $devices = array();
    $seen = array();
    foreach ($data['devices'] as $device) {
        if (
            !is_array($device)
            || !isset($device['hostName'])
            || !is_string($device['hostName'])
            || trim($device['hostName']) === ''
            || !isset($device['mac'])
            || !wol_is_valid_mac($device['mac'])
        ) {
            throw new WolException(500, '機器一覧の書式が不正です。');
        }

        $hostName = trim($device['hostName']);
        if (isset($seen[$hostName])) {
            throw new WolException(500, '機器一覧に同じ機器名が重複しています。');
        }
        $seen[$hostName] = true;

        $devices[] = array(
            'hostName' => $hostName,
            'mac' => $device['mac'],
        );
    }

    return $devices;
}

function wol_magic_packet($mac)
{
    $hardwareAddress = '';
    foreach (explode(':', $mac) as $byte) {
        $hardwareAddress .= chr(hexdec($byte));
    }
    return str_repeat(chr(255), 6) . str_repeat($hardwareAddress, 16);
}

/**
 * マジックパケットを送る。
 *
 * 送信先とポートの既定値は従来どおり。テスト時だけ
 * WOL_DESTINATION / WOL_PORT で差し替えられる。
 */
function wol_send_magic_packet($mac)
{
    if (!function_exists('socket_create')) {
        throw new WolException(500, 'PHPのsockets拡張が有効ではありません。');
    }

    $address = wol_env('WOL_DESTINATION', '192.168.1.255');
    if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false) {
        throw new WolException(500, '送信先の設定が不正です。');
    }

    $portText = wol_env('WOL_PORT', '2050');
    if (preg_match('/\A[0-9]+\z/', $portText) !== 1) {
        throw new WolException(500, 'ポートの設定が不正です。');
    }
    $port = (int) $portText;
    if ($port < 1 || $port > 65535) {
        throw new WolException(500, 'ポートの設定が不正です。');
    }

    $packet = wol_magic_packet($mac);
    $socket = @socket_create(AF_INET, SOCK_DGRAM, SOL_UDP);
    if ($socket === false) {
        $code = socket_last_error();
        throw new WolException(
            500,
            'ソケットを作成できません: ' . socket_strerror($code)
        );
    }

    try {
        if (@socket_set_option($socket, SOL_SOCKET, SO_BROADCAST, true) === false) {
            $code = socket_last_error($socket);
            throw new WolException(
                500,
                'ソケットのオプションを設定できません: ' . socket_strerror($code)
            );
        }

        $sent = @socket_sendto(
            $socket,
            $packet,
            strlen($packet),
            0,
            $address,
            $port
        );
        if ($sent === false) {
            $code = socket_last_error($socket);
            throw new WolException(
                500,
                'マジックパケットを送信できません: ' . socket_strerror($code)
            );
        }
        if ($sent !== strlen($packet)) {
            throw new WolException(500, 'マジックパケットを最後まで送信できませんでした。');
        }
    } finally {
        socket_close($socket);
    }
}

/**
 * 機器名から機器一覧を引いて起動する。任意のMACアドレスは受け付けない。
 */
function wol_wake_device($hostName)
{
    foreach (wol_load_devices() as $device) {
        if ($device['hostName'] === $hostName) {
            wol_send_magic_packet($device['mac']);
            return;
        }
    }

    throw new WolException(404, '登録されていない機器です。');
}
