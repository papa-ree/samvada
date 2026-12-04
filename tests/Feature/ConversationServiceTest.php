<?php

use Bale\Samvada\Enums\MessageDirection;
use Bale\Samvada\Enums\MessageVisibility;
use Bale\Samvada\SamvadaServiceProvider;
use Bale\Samvada\Services\ConversationService;
use Tests\Concerns\RefreshTestDatabaseSafely;

uses(RefreshTestDatabaseSafely::class);

beforeEach(function () {
    $this->app->register(SamvadaServiceProvider::class);

    config()->set('samvada.index_key', 'kunci-index-test-samvada');

    $this->service = app(ConversationService::class);
});

it('menormalkan nomor WhatsApp memakai aturan Bale Core', function () {
    expect($this->service->normalize('0812 3456 7890'))->toBe('6281234567890')
        ->and($this->service->normalize('+62 812-3456-7890'))->toBe('6281234567890')
        ->and($this->service->normalize('abc'))->toBeNull();
});

it('membuat blind index HMAC yang sama untuk nomor yang setara', function () {
    $hash = $this->service->index('081234567890');

    expect($hash)->toBe(hash_hmac('sha256', '6281234567890', 'kunci-index-test-samvada'))
        ->and($this->service->index('+62 812-3456-7890'))->toBe($hash);
});

it('menolak index tanpa kunci Samvada', function () {
    config()->set('samvada.index_key', '');

    expect(fn () => $this->service->index('081234567890'))->toThrow(RuntimeException::class);
});

it('memakai satu percakapan privat untuk format nomor yang berbeda', function () {
    $first = $this->service->forPhone('081234567890');
    $second = $this->service->forPhone('+62 812-3456-7890');

    expect($second->getKey())->toBe($first->getKey())
        ->and($first->type)->toBe('private')
        ->and($first->phone)->toBe('6281234567890')
        ->and($first->phone_hash)->toBe(hash_hmac('sha256', '6281234567890', 'kunci-index-test-samvada'))
        ->and($first->group_jid)->toBeNull();
});

it('memakai satu percakapan grup per JID', function () {
    $first = $this->service->forGroup('120363025982934543@g.us', 'Forum Bale');
    $second = $this->service->forGroup('120363025982934543@g.us', 'Nama Baru');

    expect($second->getKey())->toBe($first->getKey())
        ->and($first->type)->toBe('group')
        ->and($first->group_jid)->toBe('120363025982934543@g.us')
        ->and($first->name)->toBe('Forum Bale')
        ->and($first->phone_hash)->toBeNull();
});

it('men-seed konteks dan pesan sistem sekali per konteks', function () {
    $conversation = $this->service->seed('frasasti_aduan', 'ref-1', '081234567890', 'Aduan ref-1');

    expect($conversation->contexts()->count())->toBe(1)
        ->and($conversation->messages()->count())->toBe(1)
        ->and($conversation->unread_count)->toBe(1);

    $message = $conversation->messages()->first();

    expect($message->direction)->toBe(MessageDirection::System)
        ->and($message->visibility)->toBe(MessageVisibility::Reply)
        ->and($message->body)->toBe('Aduan ref-1');

    $again = $this->service->seed('frasasti_aduan', 'ref-1', '081234567890', 'Aduan ref-1');

    expect($again->getKey())->toBe($conversation->getKey())
        ->and($again->contexts()->count())->toBe(1)
        ->and($again->messages()->count())->toBe(1)
        ->and($again->unread_count)->toBe(1);

    $this->service->seed('rakaca_submission', 'SUB-1', '081234567890', 'Pengajuan SUB-1');

    expect($conversation->messages()->count())->toBe(2)
        ->and($conversation->contexts()->count())->toBe(2);
});
