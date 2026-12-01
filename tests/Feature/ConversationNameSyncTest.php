<?php

use App\Models\User;
use Bale\Samvada\Jobs\SyncConversationNames;
use Bale\Samvada\Livewire\Pages\Inbox\Index;
use Bale\Samvada\Services\ConversationService;
use Bale\Wara\Models\WaraContact;
use Bale\Wara\Models\WaraRoute;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Tests\Concerns\RefreshTestDatabaseSafely;

uses(RefreshTestDatabaseSafely::class);

require_once __DIR__.'/../helpers.php';

beforeEach(function () {
    samvadaSetup()->call($this);

    samvadaRoute(samvadaClient());

    foreach (['samvada.read', 'samvada.reply'] as $permission) {
        Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
    }

    $this->user = User::factory()->create();
    $this->user->givePermissionTo(['samvada.read', 'samvada.reply']);

    Livewire::actingAs($this->user);
});

function runSamvadaNameSync(): void
{
    app()->call([new SyncConversationNames, 'handle']);
}

it('mengisi nama kontak dari daftar kontak gateway', function () {
    Http::fake(['gateway.test/user/my/contacts*' => Http::response([
        'results' => ['data' => [
            ['jid' => '628123456789@s.whatsapp.net', 'name' => 'Budi Santoso'],
        ]],
    ], 200)]);

    $conversation = app(ConversationService::class)->forPhone('08123456789');

    runSamvadaNameSync();

    Http::assertSent(fn ($request) => str_contains($request->url(), '/user/my/contacts'));
    expect($conversation->fresh()->name)->toBe('Budi Santoso')
        ->and(WaraContact::query()
            ->where('device_id', 'dev-1')
            ->where('phone_hash', WaraContact::index('628123456789'))
            ->value('name'))->toBe('Budi Santoso');
});

it('memakai kontak simpanan saat gateway tidak bisa dihubungi', function () {
    Http::fake(['gateway.test/user/my/contacts*' => Http::response(['code' => 'INTERNAL'], 500)]);

    WaraContact::query()->create([
        'device_id' => 'dev-1',
        'phone' => '628123456789',
        'name' => 'Budi Santoso',
    ]);

    $conversation = app(ConversationService::class)->forPhone('08123456789');

    runSamvadaNameSync();

    expect($conversation->fresh()->name)->toBe('Budi Santoso');
});

it('tidak menimpa nama yang sudah tersimpan', function () {
    Http::fake(['gateway.test/user/my/contacts*' => Http::response([
        'results' => ['data' => [
            ['jid' => '628123456789@s.whatsapp.net', 'name' => 'Budi Santoso'],
        ]],
    ], 200)]);

    $conversation = app(ConversationService::class)->forPhone('08123456789', 'Nama Lama');

    runSamvadaNameSync();

    expect($conversation->fresh()->name)->toBe('Nama Lama');
});

it('mengisi nama grup lewat info grup gateway', function () {
    $conversation = app(ConversationService::class)->forGroup('120363025982934543@g.us');

    runSamvadaNameSync();

    expect($conversation->fresh()->name)->toBe('Forum Bale');
});

it('berhenti tanpa route samvada', function () {
    WaraRoute::query()->delete();

    $conversation = app(ConversationService::class)->forPhone('081234567890');

    runSamvadaNameSync();

    expect($conversation->fresh()->name)->toBeNull();
});

it('menampilkan nama kontak di daftar percakapan', function () {
    app(ConversationService::class)->forPhone('081234567890', 'Budi Santoso');

    Livewire::test(Index::class)->assertSee('Budi Santoso');
});

it('memicu sinkronisasi nama saat inbox dibuka dengan nama kosong', function () {
    Queue::fake();

    app(ConversationService::class)->forPhone('081234567890');

    Livewire::test(Index::class);

    Queue::assertPushed(SyncConversationNames::class);
});
