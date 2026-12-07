<?php

/**
 * @return array{documents: list<array<string, mixed>>, questions: list<array<string, mixed>>}
 */
function evaluationDataset(): array
{
    return json_decode((string) file_get_contents(dirname(__DIR__, 2).'/Fixtures/evaluation/dataset.json'), true);
}

/**
 * @return array<string, array{0: array<string, mixed>}>
 */
function evaluationDocuments(): array
{
    return array_map(fn (array $doc): array => [$doc], array_column(evaluationDataset()['documents'], null, 'id'));
}

/**
 * @return array<string, array{0: array<string, mixed>}>
 */
function evaluationQuestions(): array
{
    return array_map(fn (array $question): array => [$question], array_column(evaluationDataset()['questions'], null, 'id'));
}

test('the dataset reaches the minimum number of reference documents', function () {
    // 5 + (14 mod 4) = 7 reference documents for participant code 14.
    expect(count(evaluationDataset()['documents']))->toBeGreaterThanOrEqual(7);
});

test('the dataset reaches the minimum number of test cases', function () {
    // 12 + (14 mod 6) = 14 test cases for participant code 14. One case per document plus one per question.
    $dataset = evaluationDataset();

    expect(count($dataset['documents']) + count($dataset['questions']))->toBeGreaterThanOrEqual(14);
});

test('document ids and question ids are unique', function () {
    $dataset = evaluationDataset();
    $documentIds = array_column($dataset['documents'], 'id');
    $questionIds = array_column($dataset['questions'], 'id');

    expect($documentIds)->toBe(array_values(array_unique($documentIds)));
    expect($questionIds)->toBe(array_values(array_unique($questionIds)));
});

test('a document has text that the application accepts', function (array $doc) {
    expect(mb_strlen((string) $doc['text']))->toBeGreaterThanOrEqual(20);
    expect(mb_strlen((string) $doc['text']))->toBeLessThanOrEqual(30000);
})->with(fn () => evaluationDocuments());

test('every expected requirement keyword is written in its document', function (array $doc) {
    $missing = array_values(array_filter((array) $doc['requirements'], fn (string $keyword): bool => mb_stripos((string) $doc['text'], $keyword) === false));

    expect($missing)->toBe([]);
})->with(fn () => evaluationDocuments());

test('every expected deadline is backed by text in its document', function (array $doc) {
    expect($doc['deadlines'])->toBeArray();

    if ($doc['deadlines'] === []) {
        expect($doc['deadlines'])->toBeEmpty();

        return;
    }

    foreach ($doc['deadlines'] as $deadline) {
        expect(mb_stripos((string) $doc['text'], (string) $deadline['keyword']))->not->toBeFalse();

        if ($deadline['text'] !== null) {
            expect(mb_stripos((string) $doc['text'], (string) $deadline['text']))->not->toBeFalse();
            expect($deadline['date'])->toMatch('/^\d{4}-\d{2}-\d{2}$/');
        } else {
            expect($deadline['date'])->toBeNull();
        }
    }
})->with(fn () => evaluationDocuments());

test('a question points to a real document and its expected answer is written there', function (array $question) {
    $documents = array_column(evaluationDataset()['documents'], null, 'id');

    expect($documents)->toHaveKey($question['document']);

    $text = (string) $documents[$question['document']]['text'];
    $keywords = (array) $question['expected_keywords'];

    if ($question['answerable']) {
        $found = array_filter($keywords, fn (string $keyword): bool => mb_stripos($text, $keyword) !== false);

        expect($found)->not->toBeEmpty();
    } else {
        expect($keywords)->toBe([]);
    }
})->with(fn () => evaluationQuestions());
