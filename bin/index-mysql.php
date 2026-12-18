<?php

declare(strict_types=1);

use App\KnowledgeRag;
use NeuronAI\RAG\Document;
use NeuronAI\RAG\Splitter\DelimiterTextSplitter;

require_once dirname(__DIR__) . '/bootstrap.php';

function quote_mysql_identifier(string $identifier): string
{
    if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $identifier)) {
        throw new InvalidArgumentException("Invalid MySQL identifier: {$identifier}");
    }

    return '`' . $identifier . '`';
}

$table = app_env('MYSQL_TABLE');
$columns = array_values(array_filter(array_map('trim', explode(',', app_env('MYSQL_COLUMNS')))));
if ($columns === []) {
    throw new RuntimeException('MYSQL_COLUMNS must contain at least one column.');
}

$quotedColumns = array_map(quote_mysql_identifier(...), $columns);
$maxRows = filter_var(app_env('MYSQL_MAX_ROWS', '5000'), FILTER_VALIDATE_INT);
if ($maxRows === false || $maxRows < 1) {
    throw new RuntimeException('MYSQL_MAX_ROWS must be a positive integer.');
}

$query = sprintf(
    'SELECT %s FROM %s LIMIT %d',
    implode(', ', $quotedColumns),
    quote_mysql_identifier($table),
    $maxRows,
);

$rows = app_database()->query($query)->fetchAll();
$rag = KnowledgeRag::make();

if ($rows === []) {
    $rag->clearIndexedSource($table);
    fwrite(STDOUT, "No rows found; removed the previous index for {$table}.\n");
    exit(0);
}

$splitter = new DelimiterTextSplitter(maxLength: 1000, separator: ' ', wordOverlap: 80);
$documents = [];

foreach ($rows as $row) {
    $fields = [];
    foreach ($row as $column => $value) {
        if ($value !== null && is_scalar($value)) {
            $label = ucfirst(str_replace('_', ' ', $column));
            $fields[] = $label . ': ' . (string) $value;
        }
    }

    $content = implode("\n", $fields);
    if ($content === '') {
        continue;
    }

    $document = (new Document($content))
        ->setSourceType('mysql')
        ->setSourceName($table);
    array_push($documents, ...$splitter->splitDocument($document));
}

if ($documents === []) {
    $rag->clearIndexedSource($table);
    fwrite(STDOUT, "No usable text found; removed the previous index for {$table}.\n");
    exit(0);
}

$rag->reindexBySource($documents);
fwrite(STDOUT, sprintf("Indexed %d rows into %d RAG chunks from %s.\n", count($rows), count($documents), $table));
