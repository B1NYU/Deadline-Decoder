<?php

use App\Enums\DocumentStatus;
use App\Models\Document;
use App\Models\DocumentChunk;
use App\Models\Project;
use App\Models\User;
use App\Services\Retrieval\FulltextRetriever;

/**
 * A project with one document that holds the given texts, one chunk per text.
 *
 * @param  list<string>  $texts
 */
function projectWithChunks(array $texts, DocumentStatus $status = DocumentStatus::Completed): Project
{
    $project = Project::factory()->create();
    $document = Document::factory()->for($project)->create(['status' => $status]);

    foreach ($texts as $index => $text) {
        DocumentChunk::factory()->for($document)->create([
            'chunk_index' => $index,
            'page' => $index + 1,
            'section' => 'Bagian '.($index + 1),
            'content' => $text,
        ]);
    }

    return $project;
}

afterEach(function () {
    // These rows are committed, because MySQL full-text search only sees committed rows.
    // Remove them so tests that rely on a rolled back transaction start clean.
    User::query()->delete();
});

test('it finds the chunk that contains the words of the question and reports its source', function () {
    $project = projectWithChunks([
        'Laporan akhir dikumpulkan paling lambat Jumat dalam format PDF.',
        'Rancang ERD dengan minimal delapan entitas dan lakukan normalisasi.',
    ]);

    $results = (new FulltextRetriever)->retrieve($project, 'Kapan laporan akhir dikumpulkan?');

    expect($results)->toHaveCount(1);
    expect($results[0]->content)->toStartWith('Laporan akhir dikumpulkan');
    expect($results[0]->page)->toBe(1);
    expect($results[0]->section)->toBe('Bagian 1');
    expect($results[0]->score)->toBeGreaterThan(0.0);
});

test('it ranks the chunk that matches more words first', function () {
    $project = projectWithChunks([
        'Normalisasi tidak boleh dilewati oleh kelompok mana pun.',
        'Normalisasi basis data dilakukan hingga bentuk normal ketiga.',
    ]);

    $results = (new FulltextRetriever)->retrieve($project, 'normalisasi ketiga');

    expect($results)->toHaveCount(2);
    expect($results[0]->content)->toStartWith('Normalisasi basis data');
});

test('it returns nothing when no chunk shares a meaningful word with the question', function () {
    $project = projectWithChunks([
        'Laporan akhir dikumpulkan paling lambat Jumat dalam format PDF.',
        'Rancang ERD dengan minimal delapan entitas.',
    ]);

    expect((new FulltextRetriever)->retrieve($project, 'Siapa presiden pertama Amerika Serikat?'))->toBe([]);
});

test('it returns nothing for a question without meaningful words', function (string $question) {
    $project = projectWithChunks(['Rancang ERD dengan minimal delapan entitas.']);

    expect((new FulltextRetriever)->retrieve($project, $question))->toBe([]);
})->with([
    'only stopwords' => 'Apa yang harus dan bisa?',
    'only short words and digits' => 'ke di 8 3',
    'empty' => '',
    'only whitespace' => "  \n ",
]);

test('it never returns chunks of another project', function () {
    projectWithChunks(['Rancang ERD dengan minimal delapan entitas.']);
    $project = projectWithChunks(['Isi lain yang tidak memuat kata pencarian itu.']);

    expect((new FulltextRetriever)->retrieve($project, 'entitas'))->toBe([]);
});

test('it ignores documents that are not processed yet', function () {
    $project = projectWithChunks(['Rancang ERD dengan minimal delapan entitas.'], DocumentStatus::Pending);

    expect((new FulltextRetriever)->retrieve($project, 'entitas'))->toBe([]);
});

test('it returns at most the requested number of chunks', function () {
    $project = projectWithChunks([
        'Entitas pertama dijelaskan di sini.',
        'Entitas kedua dijelaskan di sini.',
        'Entitas ketiga dijelaskan di sini.',
        'Entitas keempat dijelaskan di sini.',
    ]);

    expect((new FulltextRetriever)->retrieve($project, 'entitas', 2))->toHaveCount(2);
});

test('search operators in the question do not break the search', function () {
    $project = projectWithChunks(['Rancang ERD dengan minimal delapan entitas.']);

    $results = (new FulltextRetriever)->retrieve($project, '"entitas" +ERD -(laporan) * <@~>');

    expect($results)->toHaveCount(1);
});

test('it keeps each meaningful word once, in order, in lower case', function () {
    expect((new FulltextRetriever)->termsOf('Kapan LAPORAN akhir dikumpulkan? Laporan!'))
        ->toBe(['laporan', 'akhir', 'dikumpulkan']);
});

test('it limits the number of search words', function () {
    config(['retrieval.max_query_terms' => 3]);

    expect((new FulltextRetriever)->termsOf('satu dua tiga empat lima enam'))->toBe(['satu', 'dua', 'tiga']);
});

test('it drops words shorter than the minimum token length', function () {
    expect((new FulltextRetriever)->termsOf('ERD 8 di SQL'))->toBe(['erd', 'sql']);
});
