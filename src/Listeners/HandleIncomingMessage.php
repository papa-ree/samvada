<?php

namespace Bale\Samvada\Listeners;

use Bale\Samvada\Jobs\StoreIncomingMessage;
use Bale\Wara\Events\WaraIncomingMessage;
use Bale\Wara\Models\WaraRoute;

class HandleIncomingMessage
{
    public function handle(WaraIncomingMessage $event): void
    {
        if ($event->event !== 'message' || ! $this->isSamvadaClient($event)) {
            return;
        }

        // Pesan yang dikirim dari perangkat WA lain ikut ditangkap. `phone`-nya
        // nomor sendiri, jadi kelayakannya dinilai dari `chatPhone()`, bukan
        // `isAddressableOneToOne()` yang memang menolak `fromMe` (dipakai Vada
        // dan Srikandi).
        if (! $event->isGroupChat()) {
            $addressable = $event->isFromMe()
                ? $event->chatPhone() !== null && ($event->hasMedia() || trim((string) $event->body) !== '')
                : $event->isAddressableOneToOne();

            if (! $addressable) {
                return;
            }
        }

        if ($event->isGroupChat() && $event->body === null && ! $event->hasMedia()) {
            return;
        }

        StoreIncomingMessage::dispatch($event);
    }

    protected function isSamvadaClient(WaraIncomingMessage $event): bool
    {
        if ($event->clientIds === []) {
            return false;
        }

        return WaraRoute::query()
            ->whereIn('client_id', $event->clientIds)
            ->where('purpose', 'samvada')
            ->where('device_id', $event->deviceId)
            ->exists();
    }
}
