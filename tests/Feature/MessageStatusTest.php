<?php

use Bale\Samvada\Enums\MessageDirection;
use Bale\Samvada\Enums\MessageVisibility;
use Bale\Samvada\Models\Message;
use Bale\Samvada\Services\ConversationService;
use Bale\Wara\Events\WaraMessageAck;
use Illuminate\Support\Facades\Event;
use Tests\Concerns\RefreshTestDatabaseSafely;

uses(RefreshTestDatabaseSafely::class);

require_once __DIR__.'/../helpers.php';

beforeEach(function () {
    samvadaSetup()->call($this);
});

function samvadaAck(array $ids, string $type, string $deviceId = 'dev-1'): WaraMessageAck
{
    return new WaraMessageAck($deviceId, $ids, $type, '628123456789@s.whatsapp.net', '628123456789');
}

function samvadaAckMessage(string $status, string $waraMessageId): Message
{
    $conversation = app(ConversationService::class)->forPhone('081234567890');

    return $conversation->messages()->create([
        'direction' => MessageDirection::Out,
        'visibility' => MessageVisibility::Reply,
        'body' => 'Sudah dibaca',
        'status' => $status,
        'wara_message_id' => $waraMessageId,
    ]);
}

function samvadaAckIncomingMessage(string $waraMessageId): Message
{
    $conversation = app(ConversationService::class)->forPhone('081234567890');

    return $conversation->messages()->create([
        'direction' => MessageDirection::In,
        'visibility' => MessageVisibility::Reply,
        'body' => 'Pesan masuk',
        'wara_message_id' => $waraMessageId,
    ]);
}

it('menaikkan status delivered lalu read', function () {
    $message = samvadaAckMessage(Message::STATUS_SENT, 'wa-1');

    Event::dispatch(samvadaAck(['wa-1'], 'delivered'));
    expect($message->refresh()->status)->toBe(Message::STATUS_DELIVERED);

    Event::dispatch(samvadaAck(['wa-1'], 'read'));
    expect($message->refresh()->status)->toBe(Message::STATUS_READ);
});

it('tidak menurunkan read saat delivered datang telat', function () {
    $message = samvadaAckMessage(Message::STATUS_READ, 'wa-2');

    Event::dispatch(samvadaAck(['wa-2'], 'delivered'));

    expect($message->refresh()->status)->toBe(Message::STATUS_READ);
});

it('mengabaikan ack read-self dan pesan masuk', function () {
    $out = samvadaAckMessage(Message::STATUS_SENT, 'wa-3');
    $in = samvadaAckIncomingMessage('wa-4');

    Event::dispatch(samvadaAck(['wa-3'], 'read-self'));
    Event::dispatch(samvadaAck(['wa-4'], 'read'));

    expect($out->refresh()->status)->toBe(Message::STATUS_SENT)
        ->and($in->refresh()->status)->toBeNull();
});
