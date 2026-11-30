<?php

use App\Enums\DocumentStatus;
use App\Models\Document;
use App\Models\DocumentChunk;
use Inertia\Testing\AssertableInertia as Assert;

test('the document page passes along the chunk that a source link points to', function () {
    $document = Document::factory()->create(['status' => DocumentStatus::Completed]);
    $chunk = DocumentChunk::factory()->for($document)->create();

    $this->actingAs($document->project->user)
        ->get(route('projects.documents.show', [$document->project, $document]).'?chunk='.$chunk->id)
        ->assertInertia(fn (Assert $page) => $page->where('highlight_chunk_id', $chunk->id));
});

test('a missing or invalid chunk parameter highlights nothing', function (string $query) {
    $document = Document::factory()->create(['status' => DocumentStatus::Completed]);

    $this->actingAs($document->project->user)
        ->get(route('projects.documents.show', [$document->project, $document]).$query)
        ->assertInertia(fn (Assert $page) => $page->where('highlight_chunk_id', null));
})->with([
    'no parameter' => '',
    'not a number' => '?chunk=abc',
    'zero' => '?chunk=0',
]);
