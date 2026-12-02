<?php

namespace Bale\Samvada\Jobs;

use Bale\Samvada\Models\Conversation;
use Bale\Samvada\Services\ConversationService;
use Bale\Wara\Contracts\WaraGateway;
use Bale\Wara\Facades\Wara;
use Bale\Wara\Models\WaraRoute;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Lengkapi nama kontak dan grup dari gateway.
 *
 * Dipisah ke antrean supaya mount inbox tidak menunggu HTTP gateway.
 */
class SyncConversationNames implements ShouldQueue
{
    use Queueable;

    public function __construct()
    {
        $this->onConnection(config('samvada.queue.connection') ?: null);
        $this->onQueue(config('samvada.queue.name', 'default'));
    }

    public function handle(WaraGateway $gateway, ConversationService $conversations): void
    {
        $deviceId = WaraRoute::query()
            ->where('purpose', 'samvada')
            ->orderByDesc('updated_at')
            ->value('device_id');

        if ($deviceId === null) {
            return;
        }

        $this->syncContacts($conversations, $deviceId);
        $this->syncGroups($gateway, $deviceId);
    }

    protected function syncContacts(ConversationService $conversations, string $deviceId): void
    {
        // Address book disegarkan job `wara:sync-contacts` (harian/manual);
        // di sini cukup membaca simpanan supaya membuka inbox tidak menunggu
        // HTTP gateway.
        $names = Wara::contacts($deviceId)
            ->mapWithKeys(function ($contact) use ($conversations): array {
                $phone = $conversations->normalize($contact->phone);

                return $phone === null ? [] : [$phone => $contact->name];
            });

        Conversation::query()
            ->where('type', 'private')
            ->whereNull('name')
            ->each(function (Conversation $conversation) use ($names, $conversations): void {
                $name = $names->get($conversations->normalize($conversation->phone));

                if ($name !== null) {
                    $conversation->forceFill(['name' => $name])->save();
                }
            });
    }

    protected function syncGroups(WaraGateway $gateway, string $deviceId): void
    {
        Conversation::query()
            ->where('type', 'group')
            ->whereNull('name')
            ->whereNotNull('group_jid')
            ->each(function (Conversation $conversation) use ($gateway, $deviceId): void {
                try {
                    $name = $gateway->groupInfo($deviceId, (string) $conversation->group_jid);
                } catch (Throwable) {
                    return;
                }

                if ($name !== null) {
                    $conversation->forceFill(['name' => $name])->save();
                }
            });
    }
}
