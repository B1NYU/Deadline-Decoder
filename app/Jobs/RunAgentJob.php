<?php

namespace App\Jobs;

use App\Enums\AnalysisStatus;
use App\Models\AgentRun;
use App\Services\Agent\AgentRunner;
use App\Services\Ai\AiRequestFailedException;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class RunAgentJob implements ShouldQueue
{
    use Queueable;

    /**
     * Stay below the queue's retry_after (600 seconds).
     */
    public int $timeout = 540;

    public int $tries = 2;

    public function __construct(public int $agentRunId) {}

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [90];
    }

    public function handle(AgentRunner $runner): void
    {
        $run = AgentRun::query()->find($this->agentRunId);

        if ($run === null || ! in_array($run->status, [AnalysisStatus::Pending, AnalysisStatus::Running], true)) {
            return;
        }

        $runner->run($run);
    }

    public function failed(?Throwable $exception): void
    {
        $run = AgentRun::query()->find($this->agentRunId);

        if ($run === null || $run->isFinished()) {
            return;
        }

        $run->fail($exception instanceof AiRequestFailedException
            ? $exception->userMessage()
            : 'Agent gagal secara tak terduga. Coba jalankan ulang.');
    }
}
