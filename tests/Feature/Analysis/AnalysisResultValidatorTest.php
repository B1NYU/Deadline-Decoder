<?php

use App\Services\Analysis\AnalysisInput;
use App\Services\Analysis\AnalysisResultValidator;
use App\Services\Analysis\AnalysisValidation;
use Illuminate\Support\Arr;

function validatorInput(): AnalysisInput
{
    return new AnalysisInput('', [
        'c1' => ['id' => 11, 'document_id' => 1, 'page' => 2, 'section' => '1. Ketentuan', 'content' => analysisChunkText()],
        'c2' => ['id' => 12, 'document_id' => 1, 'page' => 3, 'section' => null, 'content' => 'Nama berkas: NIM_NamaKetua.pdf. Keterlambatan tidak diterima.'],
    ]);
}

/**
 * @param  array<string, mixed>|string  $answer
 */
function validateAnalysis(array|string $answer): AnalysisValidation
{
    return (new AnalysisResultValidator)->validate(is_string($answer) ? $answer : json_encode($answer), validatorInput());
}

test('it accepts a valid answer and attaches the source chunk to each requirement', function () {
    $validation = validateAnalysis(validAnalysisAnswer());

    expect($validation->valid)->toBeTrue();
    expect($validation->errors)->toBe([]);
    expect($validation->warnings)->toBe([]);

    $requirement = $validation->result['requirements'][0];

    expect($requirement['evidence_verified'])->toBeTrue();
    expect($requirement['chunk']['id'])->toBe(11);
    expect($requirement['chunk']['page'])->toBe(2);
});

test('it rejects answers that are not a json object', function (string $answer) {
    $validation = validateAnalysis($answer);

    expect($validation->valid)->toBeFalse();
    expect($validation->result)->toBeNull();
})->with([
    'plain text' => 'ini bukan json',
    'a json string' => '"teks"',
    'empty' => '',
]);

test('it rejects answers that break the schema', function (string $path, mixed $value, bool $remove) {
    $answer = validAnalysisAnswer();

    if ($remove) {
        Arr::forget($answer, $path);
    } else {
        data_set($answer, $path, $value);
    }

    $validation = validateAnalysis($answer);

    expect($validation->valid)->toBeFalse();
    expect($validation->errors)->not->toBeEmpty();
    expect(count($validation->errors))->toBeLessThanOrEqual(20);
})->with([
    'missing title' => ['title', null, true],
    'requirements is not a list' => ['requirements', 'banyak', false],
    'unknown kind' => ['requirements.0.kind', 'tugas', false],
    'unknown confidence' => ['requirements.0.confidence', 'sangat', false],
    'empty quote' => ['requirements.0.evidence_quote', '', false],
    'iso date in the wrong format' => ['deadlines.0.iso_date', '11-12-2026', false],
    'impossible calendar date' => ['deadlines.0.iso_date', '2026-02-31', false],
    'ambiguity flag is not a boolean' => ['deadlines.0.is_ambiguous', 'mungkin', false],
    'missing uncertainties' => ['uncertainties', null, true],
]);

test('it rejects a reference to a chunk that does not exist', function (string $section) {
    $answer = validAnalysisAnswer();
    $answer[$section][0]['chunk_ref'] = 'c99';

    $validation = validateAnalysis($answer);

    expect($validation->valid)->toBeFalse();
    expect($validation->errors[0])->toContain("{$section}.0.chunk_ref");
})->with(['requirements', 'deadlines']);

test('it marks a quote that is not in the source as unverified instead of rejecting the answer', function () {
    $answer = validAnalysisAnswer();
    $answer['requirements'][0]['evidence_quote'] = 'Wajib memakai framework Laravel';

    $validation = validateAnalysis($answer);

    expect($validation->valid)->toBeTrue();
    expect($validation->result['requirements'][0]['evidence_verified'])->toBeFalse();
    expect($validation->warnings)->toHaveCount(1);
    expect($validation->warnings[0])->toContain('requirements.0');
});

test('it corrects the source when the quote is found in a different chunk', function () {
    $answer = validAnalysisAnswer();
    $answer['requirements'][0]['evidence_quote'] = 'NIM_NamaKetua.pdf';

    $requirement = validateAnalysis($answer)->result['requirements'][0];

    expect($requirement['evidence_verified'])->toBeTrue();
    expect($requirement['chunk']['id'])->toBe(12);
});

test('it ignores letter case and spacing when it compares a quote with the source', function () {
    $answer = validAnalysisAnswer();
    $answer['requirements'][0]['evidence_quote'] = "RANCANG   erd DENGAN\nminimal 8 entitas";

    expect(validateAnalysis($answer)->result['requirements'][0]['evidence_verified'])->toBeTrue();
});

test('it keeps a complete date that is confirmed by the source', function () {
    $deadline = validateAnalysis(validAnalysisAnswer())->result['deadlines'][0];

    expect($deadline['due_date'])->toBe('2026-12-11');
    expect($deadline['is_ambiguous'])->toBeFalse();
    expect($deadline['evidence_verified'])->toBeTrue();
});

test('it drops a date when the year is not written in the date text', function () {
    $answer = validAnalysisAnswer();
    $answer['deadlines'][0]['date_text'] = 'Jumat, 11 Desember';
    $answer['deadlines'][0]['evidence_quote'] = 'paling lambat Jumat, 11 Desember';

    $validation = validateAnalysis($answer);
    $deadline = $validation->result['deadlines'][0];

    expect($deadline['due_date'])->toBeNull();
    expect($deadline['is_ambiguous'])->toBeTrue();
    expect($validation->warnings)->toHaveCount(1);
});

test('it drops a date that the model itself flagged as ambiguous', function () {
    $answer = validAnalysisAnswer();
    $answer['deadlines'][0]['is_ambiguous'] = true;

    $deadline = validateAnalysis($answer)->result['deadlines'][0];

    expect($deadline['due_date'])->toBeNull();
    expect($deadline['is_ambiguous'])->toBeTrue();
});

test('it treats a deadline without a date as ambiguous even if the model says otherwise', function () {
    $answer = validAnalysisAnswer();
    $answer['deadlines'][0]['iso_date'] = null;
    $answer['deadlines'][0]['is_ambiguous'] = false;

    $deadline = validateAnalysis($answer)->result['deadlines'][0];

    expect($deadline['due_date'])->toBeNull();
    expect($deadline['is_ambiguous'])->toBeTrue();
});

test('it drops a date whose text is not in the source', function () {
    $answer = validAnalysisAnswer();
    $answer['deadlines'][0]['date_text'] = '12 Desember 2026';
    $answer['deadlines'][0]['iso_date'] = '2026-12-12';

    $deadline = validateAnalysis($answer)->result['deadlines'][0];

    expect($deadline['due_date'])->toBeNull();
    expect($deadline['evidence_verified'])->toBeTrue();
});

test('it drops a date when the deadline quote is not in the source', function () {
    $answer = validAnalysisAnswer();
    $answer['deadlines'][0]['evidence_quote'] = 'tenggat 30 Juni 2027';

    $deadline = validateAnalysis($answer)->result['deadlines'][0];

    expect($deadline['due_date'])->toBeNull();
    expect($deadline['evidence_verified'])->toBeFalse();
});
