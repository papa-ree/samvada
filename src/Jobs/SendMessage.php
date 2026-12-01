<?php

namespace Bale\Samvada\Jobs;

use Bale\Samvada\Enums\MessageVisibility;
use Bale\Samvada\Models\Message;
use Bale\Samvada\Support\Media;
use Bale\Wara\Exceptions\CooldownException;
use Bale\Wara\Facades\Wara;
use Bale\Wara\Models\WaraClient;
use Bale\Wara\Models\WaraRoute;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use RuntimeException;
use Throwable;

class SendMessage implements ShouldQueue
{
    use Queueable;

    public int $tries;

    public function __construct(public string $messageId)
    {
        $this->tries = max(1, (int) config('samvada.queue.tries', 3));
        $this->onConnection(config('samvada.queue.connection') ?: null);
        $this->onQueue(config('samvada.queue.name', 'default'));
    }

    public function handle(): void
    {
        $message = Message::query()->find($this->messageId);

        if (
            $message === null
            || $message->status !== Message::STATUS_QUEUED
            || $message->visibility !== MessageVisibility::Reply
        ) {
            return;
        }

        try {
            $client = WaraRoute::query()
                ->where('purpose', 'samvada')
                ->where('outbound_enabled', true)
                ->whereHas('client', function ($query): void {
                    $query->where('type', WaraClient::TYPE_SERVICE)
                        ->where('is_active', true);
                })
                ->sole()
                ->client;

            $phone = (string) $message->conversation->phone;
            $mediaType = $message->mediaType();
            $replyToMessageId = $message->replyTo?->wara_message_id;

            if ($mediaType !== null && ! $message->hasStoredMedia()) {
                // Tidak ada yang bisa diulang: berkasnya memang tidak ada.
                // GOWA tidak boleh dipanggil.
                $this->markFailed($message, new RuntimeException(__('Berkas media tidak ditemukan.')));

                return;
            }

            $result = $mediaType !== null
                ? Wara::sendMedia(
                    $mediaType,
                    $phone,
                    (string) Media::signedUrl($message),
                    $message->body ?: null,
                    client: $client,
                    notification: self::class,
                    replyToMessageId: $replyToMessageId,
                    purpose: 'samvada',
                )
                : Wara::sendMessage(
                    $phone,
                    (string) $message->body,
                    purpose: 'samvada',
                    client: $client,
                    notification: self::class,
                    replyToMessageId: $replyToMessageId,
                );

            $message->forceFill([
                'status' => Message::STATUS_SENT,
                'wara_message_id' => $result->messageId,
                'error' => null,
            ])->save();
        } catch (CooldownException $e) {
            if ($this->attempts() < $this->tries) {
                $this->release($e->retryAfter);

                return;
            }

            $this->markFailed($message, $e);
        } catch (Throwable $e) {
            if ($this->attempts() < $this->tries) {
                throw $e;
            }

            $this->markFailed($message, $e);
        }
    }

    private function markFailed(Message $message, Throwable $e): void
    {
        $message->forceFill([
            'status' => Message::STATUS_FAILED,
            'error' => $e->getMessage(),
        ])->save();
    }
}
