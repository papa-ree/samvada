<?php

namespace Bale\Samvada\Notifications;

use Bale\Samvada\Models\Message;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Str;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

class IncomingMessageNotification extends Notification implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public Message $message) {}

    public function via(object $notifiable): array
    {
        return [WebPushChannel::class];
    }

    public function toWebPush(object $notifiable, object $notification): WebPushMessage
    {
        $conversation = $this->message->conversation;
        $title = $conversation?->name ?: ($conversation?->phone ?? __('Pesan baru'));

        return (new WebPushMessage)
            ->title($title)
            ->body(Str::limit($this->message->body ?: __('Lampiran'), 120))
            ->icon(asset('favicon.ico'))
            ->tag('samvada-'.$this->message->conversation_id)
            ->renotify()
            ->data([
                'url' => route('samvada.inbox', ['conversation' => $this->message->conversation_id]),
            ]);
    }
}
