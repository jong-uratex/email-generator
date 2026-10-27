<?php
declare(strict_types=1);

// Disable error display to avoid corrupting JSON output
ini_set('display_errors', '0');
error_reporting(E_ALL);

// Set security and JSON response headers
header('Content-Type: application/json; charset=UTF-8');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');

// Only allow POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['status' => 'error', 'message' => 'Method Not Allowed']);
    exit;
}

// Ensure the data directory exists and is secured
$dataDir = __DIR__ . '/data';
if (!is_dir($dataDir)) {
    if (!mkdir($dataDir, 0755, true)) {
        http_response_code(500);
        echo json_encode(['status' => 'error', 'message' => 'Failed to initialize storage directory']);
        exit;
    }
}

// Auto-create or enforce .htaccess in the data folder
$htaccessPath = $dataDir . '/.htaccess';
if (!file_exists($htaccessPath)) {
    $htaccessRule = "<FilesMatch \"\.(csv|txt)$\">\n    Require all denied\n</FilesMatch>\n";
    file_put_contents($htaccessPath, $htaccessRule, LOCK_EX);
}

/**
 * Extracts and validates the true client IP address.
 */
function getClientIP(): string {
    $headers = [
        'HTTP_CF_CONNECTING_IP',
        'HTTP_X_FORWARDED_FOR',
        'HTTP_CLIENT_IP',
        'REMOTE_ADDR'
    ];

    foreach ($headers as $header) {
        if (!empty($_SERVER[$header])) {
            $ipList = explode(',', $_SERVER[$header]);
            $ip = trim($ipList[0]);
            if (filter_var($ip, FILTER_VALIDATE_IP)) {
                return $ip;
            }
        }
    }

    return $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
}

/**
 * Converts IP address into City and Country via IP-API.
 * Uses Cloudflare headers if present; otherwise queries with a strict timeout.
 */
function getGeoLocation(string $ip): array {
    // 1. Leverage Cloudflare's direct geo-headers if available
    $cfCity = $_SERVER['HTTP_CF_IPCITY'] ?? null;
    $cfCountry = $_SERVER['HTTP_CF_IPCOUNTRY'] ?? null;
    if ($cfCity || $cfCountry) {
        return [
            'city' => !empty($cfCity) ? trim($cfCity) : 'Unknown City',
            'country' => !empty($cfCountry) ? trim($cfCountry) : 'Unknown'
        ];
    }

    // 2. Identify local or loopback addresses
    if (
        in_array($ip, ['127.0.0.1', '::1'], true) ||
        !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)
    ) {
        return ['city' => 'Local Network', 'country' => 'Local'];
    }

    // 3. Fallback to IP-API lookup
    $url = 'http://ip-api.com/json/' . urlencode($ip) . '?fields=status,city,country';
    $streamContext = stream_context_create([
        'http' => [
            'timeout' => 2,
            'ignore_errors' => true
        ]
    ]);

    $response = @file_get_contents($url, false, $streamContext);
    if ($response) {
        $data = json_decode($response, true);
        if (isset($data['status']) && $data['status'] === 'success') {
            return [
                'city' => !empty($data['city']) ? trim($data['city']) : 'Unknown City',
                'country' => !empty($data['country']) ? trim($data['country']) : 'Unknown'
            ];
        }
    }

    return ['city' => 'Unknown City', 'country' => 'Unknown'];
}

// Parse and decode incoming JSON request
$rawInput = file_get_contents('php://input');
$payload = json_decode($rawInput, true);

if (!is_array($payload)) {
    $payload = [];
}

$event = $payload['event'] ?? 'visit';
$timestamp = date('Y-m-d H:i:s');
$ip = getClientIP();
$geo = getGeoLocation($ip);
$city = $geo['city'];
$country = $geo['country'];
$userAgent = $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown';

// Handle "copy" event
if ($event === 'copy') {
    $copiesFile = $dataDir . '/copies.csv';
    $isNewFile = !file_exists($copiesFile);

    $fp = @fopen($copiesFile, 'a');
    if (!$fp) {
        http_response_code(500);
        echo json_encode(['status' => 'error', 'message' => 'Unable to write to copies log']);
        exit;
    }

    if (flock($fp, LOCK_EX)) {
        if ($isNewFile) {
            fputcsv($fp, ['Timestamp', 'Name', 'Email', 'Company', 'City', 'Country', 'IP']);
        }

        fputcsv($fp, [
            $timestamp,
            trim((string)($payload['name'] ?? '')),
            trim((string)($payload['email'] ?? '')),
            trim((string)($payload['company'] ?? '')),
            $city,
            $country,
            $ip
        ]);

        flock($fp, LOCK_UN);
    }
    fclose($fp);

    echo json_encode(['status' => 'success', 'logged' => 'copy']);
    exit;
}

// Default: handle "visit" event
$visitsFile = $dataDir . '/visits.csv';
$isNewFile = !file_exists($visitsFile);

$fp = @fopen($visitsFile, 'a');
if (!$fp) {
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'Unable to write to visits log']);
    exit;
}

if (flock($fp, LOCK_EX)) {
    if ($isNewFile) {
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
}
fclose($fp);

echo json_encode(['status' => 'success', 'logged' => 'visit']);
