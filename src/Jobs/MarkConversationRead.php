<?php

namespace Bale\Samvada\Jobs;

use Bale\Wara\Facades\Wara;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Tanda dibaca untuk pesan masuk yang baru dibuka petugas di inbox.
 */
class MarkConversationRead implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public string $deviceId,
        public string $waraMessageId,
        public string $phone,
    ) {
        $this->onConnection(config('samvada.queue.connection') ?: null);
        $this->onQueue(config('samvada.queue.name', 'default'));
    }

    public function handle(): void
    {
        try {
            Wara::markRead($this->deviceId, $this->waraMessageId, $this->phone);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
