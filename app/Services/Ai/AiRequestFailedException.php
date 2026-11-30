<?php

namespace App\Services\Ai;

use RuntimeException;
use Throwable;

class AiRequestFailedException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly bool $retryable = false,
        public readonly ?int $status = null,
        ?Throwable $previous = null,
        public readonly bool $quotaExhausted = false,
    ) {
        parent::__construct($message, 0, $previous);
    }

    /**
     * Structured context added to the log entry when the exception is reported.
     *
     * @return array{status: int|null, retryable: bool, quota_exhausted: bool}
     */
    public function context(): array
    {
        return [
            'status' => $this->status,
            'retryable' => $this->retryable,
            'quota_exhausted' => $this->quotaExhausted,
        ];
    }

    /**
     * A message that is safe to show to the user.
     */
    public function userMessage(): string
    {
        return match (true) {
            $this->quotaExhausted => 'Kuota layanan AI sudah habis atau tidak tersedia untuk model ini. Coba lagi besok, atau hubungi pengelola aplikasi.',
            $this->status === 429 => 'Kuota layanan AI sedang dibatasi. Coba lagi beberapa menit lagi.',
            $this->retryable => 'Layanan AI sedang sibuk atau tidak dapat dihubungi. Coba lagi nanti.',
            $this->status === 401, $this->status === 403 => 'Layanan AI menolak kredensial aplikasi. Hubungi pengelola aplikasi.',
            $this->status === null => 'Layanan AI belum dikonfigurasi dengan benar.',
            default => 'Layanan AI menolak permintaan analisis ini.',
        };
    }
}
