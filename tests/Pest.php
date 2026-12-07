<?php

use App\Enums\DocumentStatus;
use App\Models\Document;
use App\Models\DocumentChunk;
use App\Models\Project;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Safety net
|--------------------------------------------------------------------------
|
| The suite wipes its database, so refuse to run against anything but a *_test database.
*/
$testConnection = $_ENV['DB_CONNECTION'] ?? $_SERVER['DB_CONNECTION'] ?? getenv('DB_CONNECTION');
$testDatabase = $_ENV['DB_DATABASE'] ?? $_SERVER['DB_DATABASE'] ?? getenv('DB_DATABASE');

if ($testConnection === 'mysql' && ! (is_string($testDatabase) && str_ends_with($testDatabase, '_test'))) {
    fwrite(STDERR, 'Tes dihentikan: DB_DATABASE harus berakhiran "_test" agar data aplikasi tidak terhapus.'.PHP_EOL);

    exit(1);
}

$envFile = dirname(__DIR__).'/.env';
$appDatabase = is_file($envFile) && preg_match('/^DB_DATABASE=(.*)$/m', (string) file_get_contents($envFile), $envMatches) === 1
    ? trim($envMatches[1], " \t\"'\r")
    : null;

if ($testConnection === 'mysql' && $appDatabase !== null && $appDatabase === $testDatabase) {
    fwrite(STDERR, 'Tes dihentikan: DB_DATABASE di .env sama dengan database tes. Tes menghapus isi database, jadi keduanya harus berbeda.'.PHP_EOL);

    exit(1);
}

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

pest()->extend(TestCase::class)
    ->use(DatabaseTruncation::class)
    ->in('Unit/Services/Retrieval');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function something()
{
    // ..
}

/**
 * Build a minimal valid PDF with one line of ASCII text per page.
 *
 * @param  list<string>  $pageTexts
 */
function fakePdf(array $pageTexts): string
{
    $objects = [
        1 => '<< /Type /Catalog /Pages 2 0 R >>',
        3 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
    ];
    $kids = [];
    $nextId = 4;

    foreach ($pageTexts as $text) {
        $pageId = $nextId;
        $contentId = $nextId + 1;
        $nextId += 2;
        $kids[] = "{$pageId} 0 R";

        $escaped = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $text);
        $stream = "BT /F1 12 Tf 72 720 Td ({$escaped}) Tj ET";

        $objects[$pageId] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents {$contentId} 0 R /Resources << /Font << /F1 3 0 R >> >> >>";
        $objects[$contentId] = '<< /Length '.strlen($stream)." >>\nstream\n{$stream}\nendstream";
    }

    $objects[2] = '<< /Type /Pages /Kids ['.implode(' ', $kids).'] /Count '.count($pageTexts).' >>';
    ksort($objects);

    $pdf = "%PDF-1.4\n";
    $offsets = [];

    foreach ($objects as $number => $body) {
        $offsets[$number] = strlen($pdf);
        $pdf .= "{$number} 0 obj\n{$body}\nendobj\n";
    }

    $xrefOffset = strlen($pdf);
    $pdf .= "xref\n0 ".(count($objects) + 1)."\n0000000000 65535 f \n";

    foreach ($offsets as $offset) {
        $pdf .= sprintf("%010d 00000 n \n", $offset);
    }

    return $pdf."trailer\n<< /Size ".(count($objects) + 1)." /Root 1 0 R >>\nstartxref\n{$xrefOffset}\n%%EOF";
}

/**
 * The text of the single chunk that most analysis tests analyse.
 */
function analysisChunkText(): string
{
    return "Rancang ERD dengan minimal 8 entitas.\n\nLaporan akhir dikumpulkan paling lambat Jumat, 11 Desember 2026 pukul 23.59 WIB.";
}

/**
 * A project with one processed document made of one chunk (reference c1).
 */
function analyzableProject(): Project
{
    $project = Project::factory()->create();
    $document = Document::factory()->for($project)->create(['status' => DocumentStatus::Completed]);

    DocumentChunk::factory()->for($document)->create([
        'chunk_index' => 0,
        'page' => 2,
        'section' => '1. Ketentuan',
        'content' => analysisChunkText(),
    ]);

    return $project;
}

/**
 * An analysis answer that is valid for the chunk created by analyzableProject().
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function validAnalysisAnswer(array $overrides = []): array
{
    return array_replace([
        'title' => 'Tugas Besar Basis Data',
        'summary' => 'Merancang basis data dan mengumpulkan laporan.',
        'requirements' => [[
            'description' => 'Rancang ERD dengan minimal 8 entitas',
            'kind' => 'requirement',
            'chunk_ref' => 'c1',
            'evidence_quote' => 'Rancang ERD dengan minimal 8 entitas',
            'confidence' => 'high',
        ]],
        'deadlines' => [[
            'label' => 'Laporan akhir',
            'date_text' => 'Jumat, 11 Desember 2026 pukul 23.59 WIB',
            'iso_date' => '2026-12-11',
            'is_ambiguous' => false,
            'chunk_ref' => 'c1',
            'evidence_quote' => 'paling lambat Jumat, 11 Desember 2026 pukul 23.59 WIB',
        ]],
        'uncertainties' => ['Durasi demo tidak disebutkan.'],
    ], $overrides);
}

/**
 * Fake Gemini so that it returns the given answers one after another, one answer per request.
 *
 * @param  array<string, mixed>|string  ...$answers
 */
function fakeGemini(array|string ...$answers): void
{
    Http::preventStrayRequests();

    $sequence = Http::sequence();

    foreach ($answers as $answer) {
        $sequence->push([
            'candidates' => [[
                'content' => ['parts' => [['text' => is_string($answer) ? $answer : json_encode($answer)]]],
                'finishReason' => 'STOP',
            ]],
            'usageMetadata' => ['promptTokenCount' => 1000, 'candidatesTokenCount' => 200, 'thoughtsTokenCount' => 50],
        ]);
    }

    Http::fake(['generativelanguage.googleapis.com/*' => $sequence]);
}
