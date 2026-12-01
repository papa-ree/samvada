<?php

use Bale\Samvada\Enums\MessageDirection;
use Bale\Samvada\Enums\MessageVisibility;
use Bale\Samvada\Jobs\SendMessage;
use Bale\Samvada\Models\Message;
use Bale\Samvada\Services\ConversationService;
use Bale\Samvada\Support\Media;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\RefreshTestDatabaseSafely;

uses(RefreshTestDatabaseSafely::class);

require_once __DIR__.'/../helpers.php';

beforeEach(function () {
    samvadaSetup()->call($this);
});

function samvadaOutgoingMessage(string $status, ?string $waraMessageId = null): Message
{
    $conversation = app(ConversationService::class)->forPhone('081234567890');

    return $conversation->messages()->create([
        'direction' => MessageDirection::Out,
        'visibility' => MessageVisibility::Reply,
        'body' => 'Sudah kami terima',
        'status' => $status,
        'wara_message_id' => $waraMessageId,
    ]);
}

it('mengirim balasan lewat route samvada dan menulis status sent', function () {
    $client = samvadaClient();
    samvadaRoute($client);
    samvadaSession();
    $message = samvadaOutgoingMessage(Message::STATUS_QUEUED);

    app()->call([new SendMessage($message->getKey()), 'handle']);

    expect($message->refresh()->status)->toBe(Message::STATUS_SENT)
        ->and($message->wara_message_id)->toBe('msg-1');

    Http::assertSent(fn ($request) => str_contains($request->url(), 'gateway.test'));
});

it('gagal jelas saat outbound route dinonaktifkan', function () {
    config()->set('samvada.queue.tries', 1);

    $client = samvadaClient();
    samvadaRoute($client)->forceFill(['outbound_enabled' => false])->save();
    samvadaSession();
    $message = samvadaOutgoingMessage(Message::STATUS_QUEUED);

    app()->call([new SendMessage($message->getKey()), 'handle']);

    expect($message->refresh()->status)->toBe(Message::STATUS_FAILED)
        ->and($message->error)->not->toBeNull();

    Http::assertNothingSent();
});

it('tidak mengirim ulang pesan yang sudah sent', function () {
    $client = samvadaClient();
    samvadaRoute($client);
    samvadaSession();
    $message = samvadaOutgoingMessage(Message::STATUS_SENT, 'msg-existing');

    app()->call([new SendMessage($message->getKey()), 'handle']);

    Http::assertNothingSent();
});

it('meneruskan reply_message_id ke gateway', function () {
    $client = samvadaClient();
    samvadaRoute($client);
    samvadaSession();

    $conversation = app(ConversationService::class)->forPhone('081234567890');
    $target = $conversation->messages()->create([
        'direction' => MessageDirection::In,
        'visibility' => MessageVisibility::Reply,
        'body' => 'Pesan asal',
        'wara_message_id' => 'wamid-target',
    ]);
    $message = $conversation->messages()->create([
        'direction' => MessageDirection::Out,
        'visibility' => MessageVisibility::Reply,
        'reply_to_id' => $target->getKey(),
        'body' => 'Balasan',
        'status' => Message::STATUS_QUEUED,
    ]);

    app()->call([new SendMessage($message->getKey()), 'handle']);

    Http::assertSent(fn ($request) => str_ends_with($request->url(), '/send/message')
        && $request['reply_message_id'] === 'wamid-target');

    expect($message->refresh()->status)->toBe(Message::STATUS_SENT);
});

it('mengirim media lewat URL bertanda tangan', function () {
    Storage::fake(Media::disk());

    $client = samvadaClient();
    samvadaRoute($client);
    samvadaSession();

    $conversation = app(ConversationService::class)->forPhone('081234567890');
    $message = $conversation->messages()->create([
        'direction' => MessageDirection::Out,
        'visibility' => MessageVisibility::Reply,
        'body' => 'Bukti',
        'status' => Message::STATUS_QUEUED,
        'media' => [
            'type' => 'image',
            'name' => 'foto.jpg',
            'mime' => 'image/webp',
            'size' => 3,
            'path' => 'samvada/x/foto.webp',
            'status' => Message::MEDIA_READY,
        ],
    ]);

    app()->call([new SendMessage($message->getKey()), 'handle']);

    Http::assertSent(function ($request) {
        $fields = collect($request->data())->keyBy('name');

        return str_ends_with($request->url(), '/send/image')
            && str_contains((string) ($fields['image_url']['contents'] ?? ''), '/samvada/media/')
            && str_contains((string) ($fields['image_url']['contents'] ?? ''), '/signed/foto.webp')
            && (string) ($fields['caption']['contents'] ?? '') === 'Bukti';
    });

    expect($message->refresh()->status)->toBe(Message::STATUS_SENT);
});

it('menandai gagal tanpa memanggil gateway saat berkas media tidak ada', function () {
    $client = samvadaClient();
    samvadaRoute($client);
    samvadaSession();

    $conversation = app(ConversationService::class)->forPhone('081234567890');
    $message = $conversation->messages()->create([
        'direction' => MessageDirection::Out,
        'visibility' => MessageVisibility::Reply,
        'status' => Message::STATUS_QUEUED,
        'media' => [
            'type' => 'image',
            'status' => Message::MEDIA_PENDING,
        ],
    ]);

    app()->call([new SendMessage($message->getKey()), 'handle']);

    expect($message->refresh()->status)->toBe(Message::STATUS_FAILED)
        ->and($message->error)->toBe(__('Berkas media tidak ditemukan.'));

    Http::assertNothingSent();
});
