<?php

declare(strict_types=1);

use App\KnowledgeRag;
use NeuronAI\Chat\Messages\UserMessage;

require_once dirname(__DIR__) . '/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');

function respond(int $status, array $body): never
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    respond(405, ['error' => 'Gunakan POST dengan JSON {"question":"..."}']);
}

$apiToken = $_ENV['API_TOKEN'] ?? '';
if (!is_string($apiToken) || strlen($apiToken) < 32) {
    respond(503, ['error' => 'API_TOKEN belum dikonfigurasi dengan aman di server.']);
}

$authorization = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
$providedToken = str_starts_with($authorization, 'Bearer ')
    ? substr($authorization, 7)
    : '';

if (!hash_equals($apiToken, $providedToken)) {
    header('WWW-Authenticate: Bearer');
    respond(401, ['error' => 'Token API tidak valid atau tidak diberikan.']);
}

$contentLength = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
if ($contentLength > 20000) {
    respond(413, ['error' => 'Ukuran request terlalu besar.']);
}

try {
    $rawBody = (string) file_get_contents('php://input');
    if (strlen($rawBody) > 20000) {
        respond(413, ['error' => 'Ukuran request terlalu besar.']);
    }

    $payload = json_decode($rawBody, true, 512, JSON_THROW_ON_ERROR);
} catch (JsonException) {
    respond(400, ['error' => 'Body harus berupa JSON yang valid.']);
}

$question = is_array($payload) && is_string($payload['question'] ?? null)
    ? trim($payload['question'])
    : '';
if ($question === '' || strlen($question) > 16000) {
    respond(400, ['error' => 'question wajib diisi dan maksimal 16000 byte.']);
}

try {
    $answer = KnowledgeRag::make(workflowId: bin2hex(random_bytes(16)))
        ->chat(new UserMessage($question))
        ->getMessage()
        ->getContent();

    respond(200, ['answer' => $answer]);
} catch (Throwable $exception) {
    error_log((string) $exception);
    respond(500, ['error' => 'RAG gagal memproses permintaan. Periksa log server.']);
}
