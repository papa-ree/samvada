<?php

use Bale\Samvada\Enums\MessageDirection;
use Bale\Samvada\Enums\MessageVisibility;
use Bale\Samvada\Models\Conversation;
use Bale\Samvada\Models\Message;
use Bale\Samvada\SamvadaServiceProvider;
use Bale\Samvada\Services\ConversationService;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\RefreshTestDatabaseSafely;

uses(RefreshTestDatabaseSafely::class);

beforeEach(function () {
    $this->app->register(SamvadaServiceProvider::class);
    config()->set('samvada.index_key', 'kunci-index-test-samvada');
});

it('menyimpan isi pesan baru sebagai ciphertext', function () {
    $conversation = Conversation::query()->create([
        'phone' => '081234567890',
        'phone_hash' => app(ConversationService::class)->index('081234567890'),
        'type' => 'private',
    ]);

    $message = $conversation->messages()->create([
        'direction' => MessageDirection::In,
        'visibility' => MessageVisibility::Reply,
        'body' => 'Isi rahasia aduan',
    ]);

    $stored = DB::table('samvada_messages')->where('id', $message->getKey())->value('body');

    expect($stored)->not->toBe('Isi rahasia aduan')
        ->and(Crypt::decrypt($stored, false))->toBe('Isi rahasia aduan')
        ->and($message->fresh()->body)->toBe('Isi rahasia aduan');
});

it('membaca baris lama yang masih plaintext tanpa mengubahnya', function () {
    $conversation = Conversation::query()->create([
        'phone' => '081234567890',
        'phone_hash' => app(ConversationService::class)->index('081234567890'),
        'type' => 'private',
    ]);

    $message = $conversation->messages()->create([
        'direction' => MessageDirection::In,
        'visibility' => MessageVisibility::Reply,
        'body' => 'Pesan lama',
    ]);

    DB::table('samvada_messages')->where('id', $message->getKey())->update(['body' => 'Pesan lama']);

    $model = Message::query()->findOrFail($message->getKey());
    $model->forceFill(['status' => Message::STATUS_READ])->save();

    expect($model->body)->toBe('Pesan lama')
        ->and(DB::table('samvada_messages')->where('id', $message->getKey())->value('body'))->toBe('Pesan lama');
});
