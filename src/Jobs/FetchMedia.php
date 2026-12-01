<?php

namespace Bale\Samvada\Jobs;

use Bale\Samvada\Models\Message;
use Bale\Samvada\Support\Media;
use Bale\Wara\Facades\Wara;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use RuntimeException;
use Throwable;

/**
 * Menarik media pesan masuk dari gateway dan menyimpannya di disk Bale.
 *
 * Dipisah dari listener karena unduhan bisa lambat; baris pesan sudah tampil
 * lebih dulu dengan status "mengunduh".
 */
class FetchMedia implements ShouldQueue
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
        $message = Message::query()->with('conversation')->find($this->messageId);

        if (
            $message === null
            || $message->mediaType() === null
            || ($message->media['status'] ?? null) !== Message::MEDIA_PENDING
        ) {
            return;
        }

        $phone = (string) $message->conversation?->phone;

        if ($phone === '' || $message->wara_message_id === null || $message->wara_device_id === null) {
            $this->markFailed($message);

            return;
        }

        try {
            $download = Wara::downloadMedia(
                (string) $message->wara_device_id,
                (string) $message->wara_message_id,
                $phone,
            );

            if ($download === null) {
                throw new RuntimeException('Gateway tidak menyediakan media untuk pesan ini.');
            }

            // Ditolak sejak awal (bukan gagal sementara), jadi jangan diulang.
            if ($download->size > Media::maxBytes()
                || ! Media::allows($message->mediaType(), $download->filename)) {
                $this->markFailed($message);

                return;
            }

            $stored = Media::save($download->contents, $message->getKey(), $download->filename);

            $message->forceFill(['media' => array_merge($message->media, [
                'path' => $stored['path'],
                'name' => $stored['name'],
                'mime' => $stored['mime'],
                'size' => $stored['size'],
                'status' => Message::MEDIA_READY,
            ])])->save();
        } catch (Throwable $e) {
            if ($this->attempts() < $this->tries) {
                throw $e;
            }

            report($e);

            $this->markFailed($message);
        }
    }

    private function markFailed(Message $message): void
    {
        $message->forceFill(['media' => array_merge($message->media ?? [], [
            'status' => Message::MEDIA_FAILED,
        ])])->save();
    }
}
