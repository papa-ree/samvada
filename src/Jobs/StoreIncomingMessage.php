<?php

namespace Bale\Samvada\Jobs;

use Bale\Core\Support\WebPushNotifier;
use Bale\Samvada\Enums\MessageDirection;
use Bale\Samvada\Enums\MessageVisibility;
use Bale\Samvada\Models\Conversation;
use Bale\Samvada\Models\Message;
use Bale\Samvada\Notifications\IncomingMessageNotification;
use Bale\Samvada\Services\ConversationService;
use Bale\Wara\Contracts\WaraGateway;
use Bale\Wara\Events\WaraIncomingMessage;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Throwable;

class StoreIncomingMessage implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly WaraIncomingMessage $event)
    {
        $this->onConnection(config('samvada.queue.connection') ?: null);
        $this->onQueue(config('samvada.queue.name', 'default'));
    }

    public function handle(ConversationService $conversations, WaraGateway $gateway): void
    {
        $syncNames = false;
        $created = null;

        DB::transaction(function () use ($conversations, $gateway, &$syncNames, &$created): void {
            $event = $this->event;

            if (
                $event->messageId !== null
                && Message::query()->where('wara_message_id', $event->messageId)->exists()
            ) {
                return;
            }

            $conversation = $event->isGroupChat()
                ? $this->groupConversation($event, $conversations, $gateway)
                : $conversations->forPhone($event->chatPhone() ?? $event->phone);

            $syncNames = $conversation->wasRecentlyCreated;

            // Kutipan hanya ditautkan bila pesan yang dikutip ada di percakapan
            // ini. Pesan lama di luar jendela simpanan tetap masuk tanpa blok
            // kutipan, dan tombstone pesan yang dihapus tetap berlaku.
            $replyToId = $event->repliedToId === null ? null : $conversation->messages()
                ->where('wara_message_id', $event->repliedToId)
                ->value('id');

            $fromMe = $event->isFromMe();

            $message = $conversation->messages()->create([
                'direction' => $fromMe ? MessageDirection::Out : MessageDirection::In,
                'visibility' => MessageVisibility::Reply,
                'reply_to_id' => $replyToId,
                'body' => $event->body,
                'wara_message_id' => $event->messageId,
                'wara_device_id' => $event->deviceId,
                'media' => $this->mediaFor($event),
                'status' => $fromMe ? Message::STATUS_SENT : null,
            ]);

            // shortcut: echo `fromMe` bisa tiba sebelum SendMessage menyimpan
            // wara_message_id, sehingga pesan Bale yang sama tercatat dua kali;
            // upgrade bila terlihat di produksi.
            $conversation->forceFill([
                'last_message_at' => $message->created_at,
                'unread_count' => $fromMe ? (int) $conversation->unread_count : (int) $conversation->unread_count + 1,
            ])->save();

            if (($message->media['status'] ?? null) === Message::MEDIA_PENDING) {
                DB::afterCommit(fn () => FetchMedia::dispatch($message->getKey()));
            }

            $created = $message;
        });

        if ($syncNames) {
            SyncConversationNames::dispatch();
        }

        // Hanya pesan masuk; push untuk balasan kita sendiri tidak berguna.
        if ($created !== null && $created->direction === MessageDirection::In) {
            WebPushNotifier::toPermission('samvada.read', new IncomingMessageNotification($created));
        }
    }

    /**
     * Media grup tidak diunduh: balasan grup tidak didukung, dan gateway hanya
     * menerima nomor telepon pada endpoint unduh. Yang tersisa hanya label.
     */
    protected function mediaFor(WaraIncomingMessage $event): ?array
    {
        $media = $event->media;

        if ($media === null || ($media['type'] ?? '') === '') {
            return null;
        }

        $type = (string) $media['type'];
        $downloadable = ! $event->isGroupChat()
            && in_array($type, ['image', 'audio', 'document'], true);

        return [
            'type' => $type,
            'name' => $media['filename'] ?? null,
            'caption' => $media['caption'] ?? null,
            'status' => $downloadable ? Message::MEDIA_PENDING : Message::MEDIA_FAILED,
        ];
    }

    protected function groupConversation(
        WaraIncomingMessage $event,
        ConversationService $conversations,
        WaraGateway $gateway,
    ): Conversation {
        $conversation = $conversations->forGroup($event->chatId);

        if ($conversation->name === null) {
            try {
                $name = $gateway->groupInfo($event->deviceId, $event->chatId);

                if ($name !== null) {
                    $conversation->forceFill(['name' => $name])->save();
                }
            } catch (Throwable) {
                // Nama grup boleh kosong; pesan tetap tersimpan.
            }
        }

        return $conversation;
    }
}
