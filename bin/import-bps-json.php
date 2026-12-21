<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/bootstrap.php';

/**
 * @param array<string, mixed> $item
 */
function bps_id(array $item, string $dimension): string
{
    $value = $item['val'] ?? null;
    if ((!is_int($value) && !is_string($value)) || !preg_match('/^\d+$/', (string) $value)) {
        throw new RuntimeException("Invalid val for BPS dimension {$dimension}.");
    }

    return (string) $value;
}

/**
 * @param array<string, mixed> $item
 */
function bps_label(array $item, string $field): string
{
    $label = $item[$field] ?? null;
    if (!is_string($label) || trim($label) === '') {
        throw new RuntimeException("Missing or invalid {$field} in BPS JSON.");
    }

    return trim($label);
}

/**
 * @return array<int, array<string, mixed>>
 */
function bps_dimension(array $payload, string $name): array
{
    $dimension = $payload[$name] ?? null;
    if (!is_array($dimension) || $dimension === []) {
        throw new RuntimeException("Missing or empty BPS dimension: {$name}.");
    }

    foreach ($dimension as $item) {
        if (!is_array($item)) {
            throw new RuntimeException("Invalid item in BPS dimension: {$name}.");
        }
    }

    return array_values($dimension);
}

/**
 * @param array<string, mixed> $payload
 * @return array<int, array{tahun: int, turunan_tahun: string, nama_indikator: string, judul_baris: string, daftar_baris: string, unit: string, nilai: int|float|string}>
 */
function map_bps_json_records(array $payload): array
{
    if (($payload['status'] ?? null) !== 'OK') {
        throw new RuntimeException('BPS JSON status is not OK.');
    }

    if (($payload['data-availability'] ?? null) !== 'available') {
        throw new RuntimeException('BPS JSON data is not available.');
    }

    $heading = bps_label($payload, 'labelvervar');
    $vervars = bps_dimension($payload, 'vervar');
    $variables = bps_dimension($payload, 'var');
    $turvars = bps_dimension($payload, 'turvar');
    $years = bps_dimension($payload, 'tahun');
    $subYears = bps_dimension($payload, 'turtahun');
    $dataContent = $payload['datacontent'] ?? null;

    if (!is_array($dataContent) || $dataContent === []) {
        throw new RuntimeException('BPS JSON has no datacontent values.');
    }

    if (count($turvars) !== 1 || bps_id($turvars[0], 'turvar') !== '0') {
        throw new RuntimeException('This table schema cannot represent multiple turvar values.');
    }

    $combinationCount = count($vervars) * count($variables) * count($turvars) * count($years) * count($subYears);
    if ($combinationCount > 250000) {
        throw new RuntimeException('BPS JSON has too many dimension combinations to import safely.');
    }

    $lookup = [];
    foreach ($vervars as $vervar) {
        foreach ($variables as $variable) {
            foreach ($turvars as $turvar) {
                foreach ($years as $year) {
                    foreach ($subYears as $subYear) {
                        $key = bps_id($vervar, 'vervar')
                            . bps_id($variable, 'var')
                            . bps_id($turvar, 'turvar')
                            . bps_id($year, 'tahun')
                            . bps_id($subYear, 'turtahun');

                        if (array_key_exists($key, $lookup)) {
                            throw new RuntimeException("Ambiguous BPS datacontent key: {$key}.");
                        }

                        $yearLabel = bps_label($year, 'label');
                        if (!ctype_digit($yearLabel) || (int) $yearLabel > 65535) {
                            throw new RuntimeException("Invalid year label in BPS JSON: {$yearLabel}.");
                        }

                        $lookup[$key] = [
                            'tahun' => (int) $yearLabel,
                            'turunan_tahun' => bps_label($subYear, 'label'),
                            'nama_indikator' => bps_label($variable, 'label'),
                            'judul_baris' => $heading,
                            'daftar_baris' => bps_label($vervar, 'label'),
                            'unit' => bps_label($variable, 'unit'),
                        ];
                    }
                }
            }
        }
    }

    $records = [];
    foreach ($dataContent as $encodedKey => $value) {
        if ($value === null) {
            continue;
        }

        if (!is_int($value) && !is_float($value) && !(is_string($value) && is_numeric($value))) {
            throw new RuntimeException("Invalid numeric value for BPS datacontent key {$encodedKey}.");
        }

        $key = (string) $encodedKey;
        if (!array_key_exists($key, $lookup)) {
            throw new RuntimeException("Cannot decode BPS datacontent key {$key} from the supplied dimensions.");
        }

        $records[] = [...$lookup[$key], 'nilai' => (string) $value];
    }

    if ($records === []) {
        throw new RuntimeException('BPS JSON contains no numeric datacontent values to import.');
    }

    return $records;
}

function fetch_bps_json(string $url): array
{
    $parts = parse_url($url);
    if ($parts === false || ($parts['scheme'] ?? null) !== 'https' || empty($parts['host'])) {
        throw new RuntimeException('BPS_JSON_URL must be a valid HTTPS URL.');
    }

    $curl = curl_init($url);
    if ($curl === false) {
        throw new RuntimeException('Could not initialize cURL.');
    }

    curl_setopt_array($curl, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS => 5,
        CURLOPT_CONNECTTIMEOUT => 15,
        CURLOPT_TIMEOUT => 90,
        CURLOPT_HTTPHEADER => ['Accept: application/json'],
        CURLOPT_USERAGENT => 'StatChatbot JSON importer/1.0',
    ]);

    $response = curl_exec($curl);
    $curlError = curl_error($curl);
    $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    curl_close($curl);

    if ($response === false) {
        throw new RuntimeException("Could not fetch BPS JSON: {$curlError}");
    }

    if ($status < 200 || $status >= 300) {
        throw new RuntimeException("BPS JSON endpoint returned HTTP {$status}.");
    }

    try {
        $payload = json_decode($response, true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException $exception) {
        throw new RuntimeException('BPS endpoint returned invalid JSON: ' . $exception->getMessage(), 0, $exception);
    }

    if (!is_array($payload)) {
        throw new RuntimeException('BPS JSON root must be an object.');
    }

    return $payload;
}

/**
 * @param array<int, array{tahun: int, turunan_tahun: string, nama_indikator: string, judul_baris: string, daftar_baris: string, unit: string, nilai: int|float|string}> $records
 */
function store_bps_records(PDO $pdo, array $records): int
{
    $groups = [];
    foreach ($records as $record) {
        $scope = [
            'tahun' => $record['tahun'],
            'turunan_tahun' => $record['turunan_tahun'],
            'nama_indikator' => $record['nama_indikator'],
            'judul_baris' => $record['judul_baris'],
        ];
        $groupKey = json_encode($scope, JSON_THROW_ON_ERROR);
        $groups[$groupKey] ??= ['scope' => $scope, 'records' => []];
        $groups[$groupKey]['records'][] = $record;
    }

    $delete = $pdo->prepare(
        'DELETE FROM knowledge_articles
         WHERE tahun = :tahun
           AND turunan_tahun = :turunan_tahun
           AND nama_indikator = :nama_indikator
           AND judul_baris = :judul_baris'
    );
    $insert = $pdo->prepare(
        'INSERT INTO knowledge_articles
            (tahun, turunan_tahun, nama_indikator, judul_baris, daftar_baris, unit, nilai)
         VALUES
            (:tahun, :turunan_tahun, :nama_indikator, :judul_baris, :daftar_baris, :unit, :nilai)'
    );

    $pdo->beginTransaction();
    try {
        $inserted = 0;
        foreach ($groups as $group) {
            $delete->execute($group['scope']);
            foreach ($group['records'] as $record) {
                $insert->execute($record);
                $inserted++;
            }
        }

        $pdo->commit();

        return $inserted;
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
}

function run_bps_import(string $url): void
{
    if ($url === '') {
        throw new RuntimeException('Pass the JSON URL or set BPS_JSON_URL in .env.');
    }

    $records = map_bps_json_records(fetch_bps_json($url));
    $inserted = store_bps_records(app_database(), $records);

    fwrite(STDOUT, sprintf("Imported %d BPS data rows into knowledge_articles.\n", $inserted));
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    try {
        run_bps_import($argv[1] ?? ($_ENV['BPS_JSON_URL'] ?? ''));
    } catch (Throwable $exception) {
        fwrite(STDERR, $exception->getMessage() . PHP_EOL);
        exit(1);
    }
}
