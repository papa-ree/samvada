<?php

namespace Bale\Samvada\Services;

use Bale\Core\Models\UserProfile;
use Bale\Samvada\Enums\MessageDirection;
use Bale\Samvada\Enums\MessageVisibility;
use Bale\Samvada\Models\Context;
use Bale\Samvada\Models\Conversation;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

class ConversationService
{
    public function normalize(?string $phone): ?string
    {
        return UserProfile::normalize($phone);
    }

    public function index(?string $phone): ?string
    {
        $normalized = $this->normalize($phone);

        if ($normalized === null) {
            return null;
        }

        $key = trim((string) config('samvada.index_key'));

        if ($key === '') {
            throw new RuntimeException('SAMVADA_INDEX_KEY belum diisi di .env.');
        }

        return hash_hmac('sha256', $normalized, $key);
    }

    public function forPhone(?string $phone, ?string $name = null): Conversation
    {
        $normalized = $this->normalize($phone);

        if ($normalized === null) {
            throw new InvalidArgumentException('Nomor WhatsApp tidak valid.');
        }

        return Conversation::query()->firstOrCreate(
            ['phone_hash' => $this->index($normalized)],
            [
                'type' => 'private',
                'phone' => $normalized,
                'name' => $name,
            ],
        );
    }

    public function forGroup(string $groupId, ?string $name = null): Conversation
    {
        return Conversation::query()->firstOrCreate(
            ['group_jid' => trim($groupId)],
            [
                'type' => 'group',
                'name' => $name,
            ],
        );
    }

    /**
     * Tautkan konteks ke percakapan yang sudah ada.
     *
     * Tidak membuat percakapan baru: backfill data lama tidak boleh memunculkan
     * chat kosong di inbox untuk nomor yang belum pernah menghubungi Bale.
     */
    public function link(string $contextType, string $contextId, ?string $phone): ?Context
    {
        $conversation = $this->find($phone);

        return $conversation?->contexts()->firstOrCreate([
            'context_type' => $contextType,
            'context_id' => $contextId,
        ]);
    }

    public function find(?string $phone): ?Conversation
    {
        $normalized = $this->normalize($phone);

        if ($normalized === null) {
            return null;
        }

        return Conversation::query()
            ->where('phone_hash', $this->index($normalized))
            ->first();
    }

    public function seed(
        string $contextType,
        string $contextId,
        ?string $phone,
        string $summary,
    ): Conversation {
        return DB::transaction(function () use ($contextType, $contextId, $phone, $summary): Conversation {
            $conversation = $this->forPhone($phone);

            $context = $this->link($contextType, $contextId, $phone);

            if ($context === null || ! $context->wasRecentlyCreated) {
                return $conversation;
            }

            $message = $conversation->messages()->create([
                'direction' => MessageDirection::System,
                'visibility' => MessageVisibility::Reply,
                'body' => $summary,
            ]);

            // Pesan sistem adalah notifikasi baru: tandai belum dibaca agar
            // admin melihatnya di daftar chat, bukan hanya saat membuka chat.
            $conversation->forceFill([
                'last_message_at' => $message->created_at,
                'unread_count' => (int) $conversation->unread_count + 1,
            ])->save();

            return $conversation;
        });
    }
}
