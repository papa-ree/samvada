<?php

use App\Models\User;
use Bale\Samvada\Enums\MessageDirection;
use Bale\Samvada\Enums\MessageVisibility;
use Bale\Samvada\Jobs\FetchMedia;
use Bale\Samvada\Models\Message;
use Bale\Samvada\Services\ConversationService;
use Bale\Samvada\Support\Media;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Tests\Concerns\RefreshTestDatabaseSafely;

uses(RefreshTestDatabaseSafely::class);

require_once __DIR__.'/../helpers.php';

beforeEach(function () {
    samvadaSetup()->call($this);
    Storage::fake(Media::disk());
});

function samvadaIncomingMedia(array $media, string $status = Message::MEDIA_PENDING): Message
{
    $conversation = app(ConversationService::class)->forPhone('628123456789');

    return $conversation->messages()->create([
        'direction' => MessageDirection::In,
        'visibility' => MessageVisibility::Reply,
        'wara_message_id' => 'msg-1',
        'wara_device_id' => 'dev-1',
        'media' => array_merge(['status' => $status], $media),
    ]);
}

it('mengunduh media masuk lewat gateway dan menyimpannya', function () {
    Http::preventStrayRequests();
    Http::fake([
        'gateway.test/message/msg-1/download*' => Http::response(['results' => [
            'media_type' => 'image',
            'filename' => 'foto.jpg',
            'file_url' => 'http://gateway.test/statics/media/628123/2026-11-30/foto.jpg',
            'file_size' => 5,
        ]], 200),
        'gateway.test/statics/*' => Http::response('hello', 200),
    ]);

    $message = samvadaIncomingMedia(['type' => 'image', 'name' => 'foto.jpg']);

    (new FetchMedia($message->getKey()))->handle();

    $message->refresh();

    expect($message->media['status'])->toBe(Message::MEDIA_READY)
        ->and($message->media['size'])->toBe(5)
        ->and($message->media['mime'])->toBe('image/jpeg')
        ->and(Storage::disk(Media::disk())->exists($message->media['path']))->toBeTrue();
});

it('menandai media di luar allowlist gagal tanpa mengulang', function () {
    Http::preventStrayRequests();
    Http::fake([
        'gateway.test/message/msg-1/download*' => Http::response(['results' => [
            'filename' => 'modul.exe',
            'file_url' => 'http://gateway.test/statics/media/x/modul.exe',
            'file_size' => 5,
        ]], 200),
        'gateway.test/statics/*' => Http::response('hello', 200),
    ]);

    $message = samvadaIncomingMedia(['type' => 'document', 'name' => 'modul.exe']);

    (new FetchMedia($message->getKey()))->handle();

    expect($message->refresh()->media['status'])->toBe(Message::MEDIA_FAILED);
});

it('menyajikan media untuk admin yang login', function () {
    foreach (['samvada.read'] as $permission) {
        Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
    }

    $user = User::factory()->create();
    $user->givePermissionTo('samvada.read');

    $message = samvadaIncomingMedia([
        'type' => 'image',
        'name' => 'foto.jpg',
        'mime' => 'image/webp',
        'size' => 3,
        'path' => 'samvada/x/foto.webp',
    ], Message::MEDIA_READY);

    Storage::disk(Media::disk())->put('samvada/x/foto.webp', 'abc');

    $this->actingAs($user)
        ->get(route('samvada.media', $message->getKey()))
        ->assertOk()
        ->assertHeader('Content-Type', 'image/webp');
});

it('mengizinkan gateway mengambil media lewat URL bertanda tangan', function () {
    $message = samvadaIncomingMedia([
        'type' => 'document',
        'name' => 'laporan.pdf',
        'mime' => 'application/pdf',
        'size' => 3,
        'path' => 'samvada/x/laporan.pdf',
    ], Message::MEDIA_READY);

    Storage::disk(Media::disk())->put('samvada/x/laporan.pdf', 'abc');

    $url = Media::signedUrl($message);

    expect($url)->toContain('/signed/laporan.pdf');

    $this->get($url)->assertOk();
});

it('membalas 410 saat berkas sudah tidak ada', function () {
    $message = samvadaIncomingMedia([
        'type' => 'image',
        'name' => 'hilang.webp',
        'mime' => 'image/webp',
        'size' => 3,
        'path' => 'samvada/x/hilang.webp',
    ], Message::MEDIA_READY);

    foreach (['samvada.read'] as $permission) {
        Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
    }

    $user = User::factory()->create();
    $user->givePermissionTo('samvada.read');

    $this->actingAs($user)
        ->get(route('samvada.media', $message->getKey()))
        ->assertStatus(410);
});
