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

try {
    $payload = json_decode((string) file_get_contents('php://input'), true, 512, JSON_THROW_ON_ERROR);
} catch (JsonException) {
    respond(400, ['error' => 'Body harus berupa JSON yang valid.']);
}

$question = is_array($payload) ? trim((string) ($payload['question'] ?? '')) : '';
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
