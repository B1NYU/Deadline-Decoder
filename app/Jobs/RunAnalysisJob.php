<?php

namespace App\Jobs;

use App\Enums\AnalysisStatus;
use App\Models\AnalysisRun;
use App\Services\Ai\AiRequestFailedException;
use App\Services\Analysis\AnalysisService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class RunAnalysisJob implements ShouldQueue
{
    use Queueable;

    /**
     * Stay below the queue's retry_after (600 seconds): a first call, two repairs, and
     * provider retries can take several minutes.
     */
    public int $timeout = 540;

    public int $tries = 3;

    public function __construct(public int $analysisRunId) {}

    /**
     * Seconds to wait before retrying after a temporary provider failure.
     *
     * @return list<int>
     */
    public function backoff(): array
    {
        return [60, 180];
    }

    public function handle(AnalysisService $service): void
    {
        $run = AnalysisRun::query()->find($this->analysisRunId);

        if ($run === null || ! in_array($run->status, [AnalysisStatus::Pending, AnalysisStatus::Running], true)) {
            return;
        }

        $service->run($run);
    }

    /**
     * Called once all attempts are used up.
     */
    public function failed(?Throwable $exception): void
    {
        $run = AnalysisRun::query()->find($this->analysisRunId);

        if ($run === null || $run->isFinished()) {
            return;
        }

        $run->fail($exception instanceof AiRequestFailedException
            ? $exception->userMessage()
            : 'Analisis gagal secara tak terduga. Coba jalankan ulang.');
    }
}
