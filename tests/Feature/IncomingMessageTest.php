<?php

use App\Models\User;
use Bale\Samvada\Enums\MessageDirection;
use Bale\Samvada\Enums\MessageVisibility;
use Bale\Samvada\Jobs\FetchMedia;
use Bale\Samvada\Jobs\StoreIncomingMessage;
use Bale\Samvada\Jobs\SyncConversationNames;
use Bale\Samvada\Models\Conversation;
use Bale\Samvada\Models\Message;
use Bale\Samvada\Notifications\IncomingMessageNotification;
use Bale\Samvada\Services\ConversationService;
use Bale\Wara\Events\WaraIncomingMessage;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Spatie\Permission\Models\Permission;
use Tests\Concerns\RefreshTestDatabaseSafely;

uses(RefreshTestDatabaseSafely::class);

require_once __DIR__.'/../helpers.php';

beforeEach(function () {
    samvadaSetup()->call($this);

    $this->client = samvadaClient();
    samvadaRoute($this->client);
});

function samvadaIncoming(array $overrides = []): WaraIncomingMessage
{
    return new WaraIncomingMessage(
        deviceId: $overrides['deviceId'] ?? 'dev-1',
        event: 'message',
        messageId: $overrides['messageId'] ?? 'msg-1',
        phone: $overrides['phone'] ?? '628123456789',
        chatId: $overrides['chatId'] ?? '628123456789@s.whatsapp.net',
        body: $overrides['body'] ?? 'Halo',
        rawBody: '{}',
        media: $overrides['media'] ?? null,
        fromMe: $overrides['fromMe'] ?? false,
        repliedToId: $overrides['repliedToId'] ?? null,
        quotedBody: $overrides['quotedBody'] ?? null,
        clientIds: $overrides['clientIds'] ?? [],
    );
}

function runSamvadaIncomingJob(WaraIncomingMessage $event): void
{
    app()->call([new StoreIncomingMessage($event), 'handle']);
}

it('mengantre pesan masuk ke job', function () {
    Queue::fake();

    Event::dispatch(samvadaIncoming(['clientIds' => [$this->client->getKey()]]));

    Queue::assertPushed(StoreIncomingMessage::class, 1);
    expect(Conversation::query()->count())->toBe(0);
});

it('tidak mengantre pesan dari client tanpa purpose samvada', function () {
    Queue::fake();
    $lain = samvadaClient('Rakaca');
    samvadaRoute($lain, 'notifikasi');

    Event::dispatch(samvadaIncoming(['clientIds' => [$lain->getKey()]]));

    Queue::assertNotPushed(StoreIncomingMessage::class);
});

it('menyimpan pesan pribadi untuk client Samvada', function () {
    $event = samvadaIncoming([
        'clientIds' => [$this->client->getKey()],
        'phone' => '628123456789',
        'chatId' => '628123456789@s.whatsapp.net',
        'body' => 'Ada masalah',
    ]);
    Event::dispatch($event);
    runSamvadaIncomingJob($event);

    $conversation = Conversation::query()->sole();

    expect($conversation->type)->toBe('private')
        ->and($conversation->phone)->toBe('628123456789')
        ->and($conversation->messages()->sole()->body)->toBe('Ada masalah')
        ->and($conversation->messages()->sole()->direction)->toBe(MessageDirection::In);
});

it('memicu sinkronisasi nama saat percakapan baru dibuat', function () {
    Queue::fake();

    $event = samvadaIncoming(['clientIds' => [$this->client->getKey()]]);
    runSamvadaIncomingJob($event);

    Queue::assertPushed(SyncConversationNames::class);
});

it('mengabaikan pesan dari client tanpa purpose samvada', function () {
    $lain = samvadaClient('Rakaca');
    samvadaRoute($lain, 'notifikasi');

    Event::dispatch(samvadaIncoming(['clientIds' => [$lain->getKey()]]));

    expect(Conversation::query()->count())->toBe(0);
});

it('menyimpan pesan grup sekali dan mengambil nama grup', function () {
    $event = samvadaIncoming([
        'clientIds' => [$this->client->getKey()],
        'chatId' => '120363025982934543@g.us',
        'body' => 'Halo grup',
    ]);

    Event::dispatch($event);
    runSamvadaIncomingJob($event);
    Event::dispatch($event);
    runSamvadaIncomingJob($event);

    $conversation = Conversation::query()->sole();

    expect($conversation->type)->toBe('group')
        ->and($conversation->group_jid)->toBe('120363025982934543@g.us')
        ->and($conversation->name)->toBe('Forum Bale')
        ->and($conversation->messages()->count())->toBe(1);
});

it('menyimpan pesan yang dikirim dari perangkat WA lain sebagai pesan keluar', function () {
    Queue::fake();

    $event = samvadaIncoming([
        'clientIds' => [$this->client->getKey()],
        'fromMe' => true,
        'phone' => '628999999999',
        'chatId' => '628123456789@s.whatsapp.net',
        'body' => 'Dibalas dari HP',
        'media' => ['type' => 'image', 'filename' => 'foto.jpg', 'caption' => null],
    ]);

    Event::dispatch($event);
    runSamvadaIncomingJob($event);

    $conversation = Conversation::query()->sole();
    $message = $conversation->messages()->sole();

    expect($conversation->phone)->toBe('628123456789')
        ->and($conversation->unread_count)->toBe(0)
        ->and($message->direction)->toBe(MessageDirection::Out)
        ->and($message->status)->toBe(Message::STATUS_SENT)
        ->and($message->media['status'])->toBe(Message::MEDIA_PENDING);
});

it('menaikkan unread hanya untuk pesan masuk', function () {
    $inbound = samvadaIncoming(['clientIds' => [$this->client->getKey()], 'messageId' => 'msg-in']);
    runSamvadaIncomingJob($inbound);

    $outbound = samvadaIncoming([
        'clientIds' => [$this->client->getKey()],
        'messageId' => 'msg-out',
        'fromMe' => true,
        'phone' => '628999999999',
        'body' => 'Dari HP',
    ]);
    runSamvadaIncomingJob($outbound);

    expect(Conversation::query()->sole()->unread_count)->toBe(1);
});

it('menyimpan pesan grup dari perangkat lain tanpa menaikkan unread', function () {
    $event = samvadaIncoming([
        'clientIds' => [$this->client->getKey()],
        'fromMe' => true,
        'chatId' => '120363025982934543@g.us',
        'body' => 'Dari HP di grup',
    ]);
    runSamvadaIncomingJob($event);

    $conversation = Conversation::query()->sole();

    expect($conversation->type)->toBe('group')
        ->and($conversation->unread_count)->toBe(0)
        ->and($conversation->messages()->sole()->direction)->toBe(MessageDirection::Out);
});

it('mengabaikan pesan dari perangkat lain tanpa chat pribadi yang sah', function () {
    $event = samvadaIncoming([
        'clientIds' => [$this->client->getKey()],
        'fromMe' => true,
        'chatId' => '120363025982934543@newsletter',
    ]);

    Event::dispatch($event);

    expect(Conversation::query()->count())->toBe(0);
});

it('tidak menyimpan ulang echo pesan yang dikirim dari perangkat lain', function () {
    $event = samvadaIncoming([
        'clientIds' => [$this->client->getKey()],
        'fromMe' => true,
        'phone' => '628999999999',
        'body' => 'Sekali saja',
    ]);

    runSamvadaIncomingJob($event);
    runSamvadaIncomingJob($event);

    expect(Conversation::query()->sole()->messages()->count())->toBe(1);
});

it('tidak menyimpan ulang pesan dengan id yang sama', function () {
    $event = samvadaIncoming(['clientIds' => [$this->client->getKey()]]);

    Event::dispatch($event);
    runSamvadaIncomingJob($event);
    Event::dispatch($event);
    runSamvadaIncomingJob($event);

    expect(Conversation::query()->sole()->messages()->count())->toBe(1);
});

it('menautkan pesan masuk yang membalas pesan di percakapan yang sama', function () {
    $first = samvadaIncoming(['clientIds' => [$this->client->getKey()], 'messageId' => 'msg-1', 'body' => 'Pertanyaan']);
    runSamvadaIncomingJob($first);

    $reply = samvadaIncoming([
        'clientIds' => [$this->client->getKey()],
        'messageId' => 'msg-2',
        'body' => 'Balasan',
        'repliedToId' => 'msg-1',
        'quotedBody' => 'Pertanyaan',
    ]);
    runSamvadaIncomingJob($reply);

    $conversation = Conversation::query()->sole();
    $stored = $conversation->messages()->where('wara_message_id', 'msg-2')->sole();

    expect($stored->reply_to_id)->toBe($conversation->messages()->where('wara_message_id', 'msg-1')->value('id'))
        ->and($stored->replyTo?->body)->toBe('Pertanyaan');
});

it('tidak menautkan kutipan dari percakapan lain atau pesan yang tidak tersimpan', function () {
    $other = app(ConversationService::class)->forPhone('081298765432');
    $other->messages()->create([
        'direction' => MessageDirection::In,
        'visibility' => MessageVisibility::Reply,
        'body' => 'Pesan lain',
        'wara_message_id' => 'msg-asing',
    ]);

    runSamvadaIncomingJob(samvadaIncoming(['messageId' => 'msg-3', 'repliedToId' => 'msg-asing', 'body' => 'Balasan 1']));
    runSamvadaIncomingJob(samvadaIncoming(['messageId' => 'msg-4', 'repliedToId' => 'msg-hilang', 'body' => 'Balasan 2']));

    $conversation = app(ConversationService::class)->forPhone('628123456789');

    expect($conversation->messages()->where('wara_message_id', 'msg-3')->sole()->reply_to_id)->toBeNull()
        ->and($conversation->messages()->where('wara_message_id', 'msg-4')->sole()->reply_to_id)->toBeNull();
});

it('menyimpan media masuk sebagai pending dan mengantre unduhan', function () {
    Queue::fake();

    $event = samvadaIncoming([
        'clientIds' => [$this->client->getKey()],
        'media' => ['type' => 'image', 'filename' => 'foto.jpg', 'caption' => null],
    ]);
    runSamvadaIncomingJob($event);

    $message = Conversation::query()->sole()->messages()->sole();

    expect($message->mediaType())->toBe('image')
        ->and($message->media['status'])->toBe(Message::MEDIA_PENDING);

    Queue::assertPushed(FetchMedia::class, fn ($job) => $job->messageId === $message->getKey());
});

it('mengirim web push pesan masuk ke pemegang permission samvada.read', function () {
    Notification::fake();

    $user = User::factory()->create();
    Permission::findOrCreate('samvada.read');
    $user->givePermissionTo('samvada.read');

    runSamvadaIncomingJob(samvadaIncoming(['messageId' => 'msg-push', 'body' => 'Pesan penting']));

    Notification::assertSentTo($user, IncomingMessageNotification::class, function (IncomingMessageNotification $notification) {
        return $notification->message->body === 'Pesan penting';
    });
});

it('tidak mengirim web push untuk pesan keluar', function () {
    Notification::fake();

    $user = User::factory()->create();
    Permission::findOrCreate('samvada.read');
    $user->givePermissionTo('samvada.read');

    runSamvadaIncomingJob(samvadaIncoming(['messageId' => 'msg-out', 'fromMe' => true]));

    Notification::assertNotSentTo($user, IncomingMessageNotification::class);
});
