<?php
header('Content-Type: application/json; charset=UTF-8');

// Ensure data directory exists
$dataDir = __DIR__ . '/data';
if (!is_dir($dataDir)) {
    mkdir($dataDir, 0755, true);
}

// Helper to determine visitor IP
function getClientIP() {
    $keys = [
        'HTTP_CF_CONNECTING_IP',
        'HTTP_X_FORWARDED_FOR',
        'HTTP_CLIENT_IP',
        'REMOTE_ADDR'
    ];
    foreach ($keys as $key) {
        if (!empty($_SERVER[$key])) {
            $ipList = explode(',', $_SERVER[$key]);
            $ip = trim($ipList[0]);
            if (filter_var($ip, FILTER_VALIDATE_IP)) {
                return $ip;
            }
        }
    }
    return $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
}

// Convert IP to City & Country via IP-API
function getGeoLocation($ip) {
    if (in_array($ip, ['127.0.0.1', '::1']) || strpos($ip, '192.168.') === 0 || strpos($ip, '10.') === 0) {
        return ['city' => 'Local Network', 'country' => 'Local'];
    }

    $url = "http://ip-api.com/json/" . urlencode($ip) . "?fields=status,city,country";
    $ctx = stream_context_create(['http' => ['timeout' => 2]]);
    $res = @file_get_contents($url, false, $ctx);

    if ($res) {
        $json = json_decode($res, true);
        if (isset($json['status']) && $json['status'] === 'success') {
            return [
                'city' => !empty($json['city']) ? $json['city'] : 'Unknown City',
                'country' => !empty($json['country']) ? $json['country'] : 'Unknown'
            ];
        }
    }
    return ['city' => 'Unknown City', 'country' => 'Unknown'];
}

// Read incoming JSON body
$raw = file_get_contents('php://input');
$payload = json_decode($raw, true) ?: [];
$event = $payload['event'] ?? 'visit';

$timestamp = date('Y-m-d H:i:s');
$ip = getClientIP();
$geo = getGeoLocation($ip);
$city = $geo['city'];
$country = $geo['country'];
$userAgent = $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown';

if ($event === 'copy') {
    $copiesFile = $dataDir . '/copies.csv';
    $writeHeader = !file_exists($copiesFile);

    $fp = fopen($copiesFile, 'a');
    if ($fp && flock($fp, LOCK_EX)) {
        if ($writeHeader) {
            fputcsv($fp, ['Timestamp', 'Name', 'Email', 'Company', 'City', 'Country', 'IP']);
        }
        fputcsv($fp, [
            $timestamp,
            $payload['name'] ?? '',
            $payload['email'] ?? '',
            $payload['company'] ?? '',
            $city,
            $country,
            $ip
        ]);
        flock($fp, LOCK_UN);
        fclose($fp);
    }
    echo json_encode(['status' => 'success', 'logged' => 'copy']);
    exit;
}

// Default: visit event
$visitsFile = $dataDir . '/visits.csv';
$writeHeader = !file_exists($visitsFile);

$fp = fopen($visitsFile, 'a');
if ($fp && flock($fp, LOCK_EX)) {
    if ($writeHeader) {
        fputcsv($fp, ['Timestamp', 'IP', 'City', 'Country', 'UserAgent']);
    }
    fputcsv($fp, [
        $timestamp,
        $ip,
        $city,
        $country,
        $userAgent
    ]);
    flock($fp, LOCK_UN);
    fclose($fp);
}

echo json_encode(['status' => 'success', 'logged' => 'visit']);
