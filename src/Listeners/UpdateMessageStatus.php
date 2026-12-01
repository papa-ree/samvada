<?php

namespace Bale\Samvada\Listeners;

use Bale\Samvada\Enums\MessageDirection;
use Bale\Samvada\Models\Message;
use Bale\Wara\Events\WaraMessageAck;
use Throwable;

class UpdateMessageStatus
{
    // Ack terlambat tidak boleh menurunkan status yang sudah naik.
    protected const ORDER = [
        Message::STATUS_QUEUED => 0,
        Message::STATUS_SENT => 1,
        Message::STATUS_DELIVERED => 2,
        Message::STATUS_READ => 3,
    ];

    public function handle(WaraMessageAck $event): void
    {
        $status = match ($event->receiptType) {
            'delivered' => Message::STATUS_DELIVERED,
            'read', 'played' => Message::STATUS_READ,
            default => null,
        };

        if ($status === null || $event->messageIds === []) {
            return;
        }

        $rank = self::ORDER[$status];

        try {
            Message::query()
                ->where('direction', MessageDirection::Out->value)
                ->whereIn('wara_message_id', $event->messageIds)
                ->get()
                ->each(function (Message $message) use ($status, $rank): void {
                    if ($rank > (self::ORDER[$message->status] ?? -1)) {
                        $message->forceFill(['status' => $status])->save();
                    }
                });
        } catch (Throwable $e) {
            report($e);
        }
    }
}
