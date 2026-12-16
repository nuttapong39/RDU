<?php

/*
 * RDU Dashboard: installation registry receiver (ADR 0007). One file for a public HTTPS website with PHP 7.4+.
 *
 *   POST  a hospital's install reports itself (JSON, no key)
 *   GET   the distributor's install reads the list (header X-Registry-Key)
 *
 * Put beside it, by hand, rdu-registry-config.php containing:   <?php return ['read_key' => 'a long random text'];
 * The data goes to rdu-registry-data.php (the folder must be writable by PHP). That file starts with "exit", so a
 * browser that asks for it gets nothing.
 */

const RDU_REGISTRY_MAX_ROWS = 500;

/** @return array{0: int, 1: array<string, mixed>} HTTP status and JSON body */
function rdu_registry_handle(string $method, string $body, string $givenKey, string $readKey, string $dataFile): array
{
    if ($method === 'GET') {
        if ($readKey === '' || ! hash_equals($readKey, $givenKey)) {
            return [403, ['error' => 'forbidden']];
        }

        return [200, ['rows' => array_values(rdu_registry_read($dataFile))]];
    }
    if ($method !== 'POST') {
        return [405, ['error' => 'method not allowed']];
    }

    $in = strlen($body) <= 4096 ? json_decode($body, true) : null;
    $text = function ($key, int $max) use ($in): string {
        $value = is_array($in) && is_string($in[$key] ?? null) ? $in[$key] : '';
        $value = (string) preg_replace('/[\x00-\x1F\x7F<>]/u', '', $value);

        return function_exists('mb_substr') ? mb_substr($value, 0, $max) : substr($value, 0, $max * 4);
    };
    $hospcode = $text('hospcode', 5);
    if (! preg_match('/^\d{5}$/', $hospcode) || $text('name', 120) === '') {
        return [422, ['error' => 'invalid']];
    }

    $lock = fopen($dataFile.'.lock', 'c');
    if ($lock === false || ! flock($lock, LOCK_EX)) {
        return [500, ['error' => 'cannot write']];
    }
    $rows = rdu_registry_read($dataFile);
    if (! isset($rows[$hospcode]) && count($rows) >= RDU_REGISTRY_MAX_ROWS) {
        flock($lock, LOCK_UN);

        return [429, ['error' => 'full']];
    }
    $now = date(DATE_ATOM);
    $login = $text('last_login_on', 10);
    $rows[$hospcode] = [
        'hospcode'      => $hospcode,
        'name'          => $text('name', 120),
        'province'      => $text('province', 2),
        'version'       => $text('version', 20),
        'last_login_on' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $login) ? $login : '',
        'first_seen'    => $rows[$hospcode]['first_seen'] ?? $now,
        'last_seen'     => $now,
    ];
    $written = file_put_contents($dataFile, "<?php exit; ?>\n".json_encode($rows, JSON_UNESCAPED_UNICODE));
    flock($lock, LOCK_UN);

    return $written === false ? [500, ['error' => 'cannot write']] : [200, ['ok' => true]];
}

/** @return array<string, array<string, string>> */
function rdu_registry_read(string $dataFile): array
{
    $raw = is_file($dataFile) ? (string) file_get_contents($dataFile) : '';
    $pos = strpos($raw, "\n");
    $rows = $pos === false ? null : json_decode(substr($raw, $pos + 1), true);

    return is_array($rows) ? $rows : [];
}

if (! defined('RDU_REGISTRY_LIB')) {
    $configFile = __DIR__.'/rdu-registry-config.php';
    $config = is_file($configFile) ? require $configFile : [];
    [$status, $out] = rdu_registry_handle(
        $_SERVER['REQUEST_METHOD'] ?? 'GET',
        (string) file_get_contents('php://input', false, null, 0, 4097),
        (string) ($_SERVER['HTTP_X_REGISTRY_KEY'] ?? ''),
        (string) ($config['read_key'] ?? ''),
        __DIR__.'/rdu-registry-data.php'
    );
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($out, JSON_UNESCAPED_UNICODE);
}
