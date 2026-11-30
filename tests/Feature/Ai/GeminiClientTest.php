<?php

use App\Services\Ai\AiClient;
use App\Services\Ai\AiRequestFailedException;
use App\Services\Ai\AiResponse;
use App\Services\Ai\GeminiClient;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * @return array<string, mixed>
 */
function geminiBody(string $text): array
{
    return [
        'candidates' => [[
            'content' => ['parts' => [
                ['text' => 'pikiran internal model', 'thought' => true],
                ['text' => $text],
            ]],
            'finishReason' => 'STOP',
        ]],
        'usageMetadata' => [
            'promptTokenCount' => 100,
            'candidatesTokenCount' => 40,
            'thoughtsTokenCount' => 12,
        ],
    ];
}

/**
 * @return array<string, mixed>
 */
function geminiQuotaError(string $quotaId, string $quotaValue): array
{
    return [
        'error' => [
            'code' => 429,
            'message' => 'You exceeded your current quota, please check your plan and billing details.',
            'status' => 'RESOURCE_EXHAUSTED',
            'details' => [
                [
                    '@type' => 'type.googleapis.com/google.rpc.QuotaFailure',
                    'violations' => [[
                        'quotaMetric' => 'generativelanguage.googleapis.com/generate_content_free_tier_requests',
                        'quotaId' => $quotaId,
                        'quotaValue' => $quotaValue,
                    ]],
                ],
                ['@type' => 'type.googleapis.com/google.rpc.RetryInfo', 'retryDelay' => '38s'],
            ],
        ],
    ];
}

function fakeGeminiEndpoint(mixed $response): void
{
    Http::preventStrayRequests();
    Http::fake(['generativelanguage.googleapis.com/*' => $response]);
}

function askGemini(?string $thinkingLevel = null): AiResponse
{
    return app(AiClient::class)->generateStructured('Sistem', 'Dokumen', ['type' => 'object'], $thinkingLevel);
}

beforeEach(function () {
    config([
        'ai.default' => 'gemini',
        'ai.gemini.api_key' => 'kunci-rahasia-uji',
        'ai.gemini.model' => 'gemini-3.8-flash',
        'ai.gemini.thinking_level' => 'low',
        'ai.gemini.retry_backoff_ms' => [0, 0],
    ]);
});

test('it returns the answer with its token usage', function () {
    fakeGeminiEndpoint(Http::response(geminiBody('{"title":"Uji"}')));

    $response = askGemini();

    expect($response->text)->toBe('{"title":"Uji"}');
    expect($response->model)->toBe('gemini-3.8-flash');
    expect($response->inputTokens)->toBe(100);
    expect($response->outputTokens)->toBe(40);
    expect($response->thinkingTokens)->toBe(12);
    expect($response->finishReason)->toBe('STOP');
});

test('it leaves the models thinking text out of the answer', function () {
    fakeGeminiEndpoint(Http::response(geminiBody('{"ok":true}')));

    expect(askGemini()->text)->not->toContain('pikiran internal model');
});

test('it sends the api key in a header and never in the url', function () {
    fakeGeminiEndpoint(Http::response(geminiBody('{}')));

    askGemini();

    Http::assertSent(fn (Request $request): bool => $request->hasHeader('x-goog-api-key', 'kunci-rahasia-uji')
        && ! str_contains($request->url(), 'kunci-rahasia-uji')
        && str_contains($request->url(), 'gemini-3.8-flash:generateContent'));
});

test('it sends the prompts, the schema, and the default thinking level', function () {
    fakeGeminiEndpoint(Http::response(geminiBody('{}')));

    askGemini();

    Http::assertSent(fn (Request $request): bool => $request['systemInstruction']['parts'][0]['text'] === 'Sistem'
        && $request['contents'][0]['parts'][0]['text'] === 'Dokumen'
        && $request['generationConfig']['responseFormat']['text']['schema'] === ['type' => 'object']
        && $request['generationConfig']['thinkingConfig']['thinkingLevel'] === 'low');
});

test('it lets the caller override the thinking level', function () {
    fakeGeminiEndpoint(Http::response(geminiBody('{}')));

    askGemini('high');

    Http::assertSent(fn (Request $request): bool => $request['generationConfig']['thinkingConfig']['thinkingLevel'] === 'high');
});

test('it retries a per-minute quota and then succeeds', function () {
    fakeGeminiEndpoint(Http::sequence()
        ->push(geminiQuotaError('GenerateRequestsPerMinutePerProjectPerModel-FreeTier', '5'), 429)
        ->push(geminiBody('{"ok":true}')));

    $response = askGemini();

    expect($response->text)->toBe('{"ok":true}');
    Http::assertSentCount(2);
});

test('it retries a temporary server error and then succeeds', function () {
    fakeGeminiEndpoint(Http::sequence()
        ->push(['error' => ['message' => 'sibuk']], 503)
        ->push(geminiBody('{"ok":true}')));

    $response = askGemini();

    expect($response->text)->toBe('{"ok":true}');
    Http::assertSentCount(2);
});

test('it throws a retryable error when rate limiting persists', function () {
    fakeGeminiEndpoint(Http::response(['error' => ['message' => 'terlalu cepat']], 429));

    expect(fn () => askGemini())->toThrow(function (AiRequestFailedException $exception) {
        expect($exception->retryable)->toBeTrue();
        expect($exception->quotaExhausted)->toBeFalse();
        expect($exception->status)->toBe(429);
    });

    Http::assertSentCount(3);
});

test('it does not retry a quota that stays exhausted', function (string $quotaId, string $quotaValue) {
    fakeGeminiEndpoint(Http::response(geminiQuotaError($quotaId, $quotaValue), 429));

    expect(fn () => askGemini())->toThrow(function (AiRequestFailedException $exception) {
        expect($exception->retryable)->toBeFalse();
        expect($exception->quotaExhausted)->toBeTrue();
        expect($exception->status)->toBe(429);
    });

    Http::assertSentCount(1);
})->with([
    'daily quota' => ['GenerateRequestsPerDayPerProjectPerModel-FreeTier', '20'],
    'no quota at all for the model' => ['GenerateRequestsPerMinutePerProjectPerModel-FreeTier', '0'],
]);

test('it does not retry a zero limit that is only described in the message', function () {
    fakeGeminiEndpoint(Http::response(
        ['error' => ['message' => 'Quota exceeded for metric: x, limit: 0, model: gemini-3.8-flash']],
        429,
    ));

    expect(fn () => askGemini())->toThrow(function (AiRequestFailedException $exception) {
        expect($exception->quotaExhausted)->toBeTrue();
    });

    Http::assertSentCount(1);
});

test('an exhausted quota tells the user to try again tomorrow', function () {
    fakeGeminiEndpoint(Http::response(geminiQuotaError('GenerateRequestsPerDayPerProjectPerModel-FreeTier', '20'), 429));

    try {
        askGemini();
    } catch (AiRequestFailedException $exception) {
        expect($exception->userMessage())->toContain('besok');

        return;
    }

    $this->fail('Expected an AiRequestFailedException.');
});

test('it does not retry permanent client errors', function (int $status) {
    fakeGeminiEndpoint(Http::response(['error' => ['message' => 'ditolak']], $status));

    expect(fn () => askGemini())->toThrow(function (AiRequestFailedException $exception) use ($status) {
        expect($exception->retryable)->toBeFalse();
        expect($exception->status)->toBe($status);
    });

    Http::assertSentCount(1);
})->with([
    'bad request' => 400,
    'unauthorized' => 401,
    'forbidden' => 403,
    'not found' => 404,
]);

test('it reports a retryable failure when the connection fails', function () {
    fakeGeminiEndpoint(Http::failedConnection());

    expect(fn () => askGemini())->toThrow(function (AiRequestFailedException $exception) {
        expect($exception->retryable)->toBeTrue();
    });
});

test('it throws when the model returns no text', function () {
    fakeGeminiEndpoint(Http::response(['promptFeedback' => ['blockReason' => 'SAFETY']]));

    expect(fn () => askGemini())->toThrow(AiRequestFailedException::class, 'SAFETY');
});

test('it refuses to call the provider without an api key', function () {
    Http::preventStrayRequests();
    config(['ai.gemini.api_key' => null]);

    expect(fn () => askGemini())->toThrow(AiRequestFailedException::class, 'GEMINI_API_KEY');

    Http::assertNothingSent();
});

test('error messages never contain the api key', function () {
    fakeGeminiEndpoint(Http::response(['error' => ['message' => 'schema ditolak']], 400));

    try {
        askGemini();
    } catch (AiRequestFailedException $exception) {
        expect($exception->getMessage())->toContain('schema ditolak');
        expect($exception->getMessage())->not->toContain('kunci-rahasia-uji');

        return;
    }

    $this->fail('Expected an AiRequestFailedException.');
});

test('the container resolves the configured provider', function () {
    expect(app(AiClient::class))->toBeInstanceOf(GeminiClient::class);
});

test('the container refuses an unknown provider', function () {
    config(['ai.default' => 'tidak-ada']);

    expect(fn () => app(AiClient::class))->toThrow(InvalidArgumentException::class);
});
