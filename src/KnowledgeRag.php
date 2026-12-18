<?php

declare(strict_types=1);

namespace App;

use NeuronAI\Providers\AIProviderInterface;
use NeuronAI\Providers\Ollama\Ollama;
use NeuronAI\RAG\Embeddings\EmbeddingsProviderInterface;
use NeuronAI\RAG\Embeddings\OllamaEmbeddingsProvider;
use NeuronAI\RAG\RAG;
use NeuronAI\RAG\VectorStore\FileVectorStore;
use NeuronAI\RAG\VectorStore\Filter\Filter;
use NeuronAI\RAG\VectorStore\VectorStoreInterface;
use NeuronAI\Chat\Messages\SystemMessage;

final class KnowledgeRag extends RAG
{
    protected function provider(): AIProviderInterface
    {
        return new Ollama(
            url: app_env('OLLAMA_URL', 'http://localhost:11434/api'),
            model: app_env('OLLAMA_CHAT_MODEL', 'qwen2.5:3b'),
            parameters: ['temperature' => 0.2],
        );
    }

    protected function embeddings(): EmbeddingsProviderInterface
    {
        return new OllamaEmbeddingsProvider(
            model: app_env('OLLAMA_EMBEDDING_MODEL', 'nomic-embed-text'),
            url: app_env('OLLAMA_URL', 'http://localhost:11434/api'),
        );
    }

    protected function vectorStore(): VectorStoreInterface
    {
        return self::createVectorStore();
    }

    protected function instructions(): SystemMessage|string
    {
        return <<<'PROMPT'
Kamu adalah asisten yang menjawab berdasarkan konteks yang disertakan setelah pertanyaan.
Gunakan hanya informasi yang relevan dari konteks. Jika jawabannya tidak ditemukan di konteks,
katakan dengan jelas bahwa informasi tersebut tidak tersedia. Jangan mengarang fakta.
Jawab dalam bahasa yang digunakan pengguna.
PROMPT;
    }

    public function clearIndexedSource(string $sourceName): void
    {
        self::createVectorStore()->delete(
            Filter::where('sourceType', 'mysql')->where('sourceName', $sourceName),
        );
    }

    private static function createVectorStore(): FileVectorStore
    {
        $directory = app_env('RAG_VECTOR_DIR', 'storage/vectors');
        if (!str_starts_with($directory, DIRECTORY_SEPARATOR) && !preg_match('/^[A-Za-z]:[\\\\\/]/', $directory)) {
            $directory = dirname(__DIR__) . DIRECTORY_SEPARATOR . $directory;
        }

        return new FileVectorStore(directory: $directory, topK: 5);
    }
}
