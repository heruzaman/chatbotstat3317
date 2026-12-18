<?php

declare(strict_types=1);

$question = trim(implode(' ', array_slice($argv, 1)));
if ($question === '') {
    fwrite(STDOUT, 'Pertanyaan: ');
    $question = trim((string) fgets(STDIN));
}

if ($question === '') {
    fwrite(STDERR, "Pertanyaan tidak boleh kosong.\n");
    exit(1);
}

if (!function_exists('curl_init')) {
    fwrite(STDERR, "Ekstensi PHP cURL belum aktif.\n");
    exit(1);
}

$apiUrl = getenv('RAG_API_URL') ?: 'http://127.0.0.1:8000/';
$apiToken = getenv('RAG_API_TOKEN') ?: '';
if (strlen($apiToken) < 32) {
    fwrite(STDERR, "Atur RAG_API_TOKEN ke token API dari pemilik server.\n");
    exit(1);
}

$payload = json_encode(['question' => $question], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

$curl = curl_init($apiUrl);
curl_setopt_array($curl, [
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => $payload,
    CURLOPT_HTTPHEADER => [
        'Content-Type: application/json',
        'Authorization: Bearer ' . $apiToken,
    ],
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT => 120,
]);

$response = curl_exec($curl);
if ($response === false) {
    $error = curl_error($curl);
    curl_close($curl);
    fwrite(STDERR, "Gagal menghubungi API: {$error}\n");
    exit(1);
}

$statusCode = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
curl_close($curl);

try {
    $result = json_decode($response, true, 512, JSON_THROW_ON_ERROR);
} catch (JsonException $exception) {
    fwrite(STDERR, "Respons API bukan JSON yang valid: {$exception->getMessage()}\n");
    exit(1);
}

if ($statusCode < 200 || $statusCode >= 300) {
    $message = is_array($result) ? ($result['error'] ?? $response) : $response;
    fwrite(STDERR, "API mengembalikan HTTP {$statusCode}: {$message}\n");
    exit(1);
}

if (!is_array($result) || !isset($result['answer']) || !is_string($result['answer'])) {
    fwrite(STDERR, "Respons API tidak memiliki properti answer yang valid.\n");
    exit(1);
}

fwrite(STDOUT, $result['answer'] . PHP_EOL);
