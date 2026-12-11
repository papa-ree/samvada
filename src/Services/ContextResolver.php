<?php

namespace Bale\Samvada\Services;

use Bale\Samvada\Contracts\ContextBadges;
use Bale\Samvada\Models\Context;
use Bale\Samvada\Models\Conversation;
use Bale\Samvada\Support\ContactContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Throwable;

/**
 * Mengubah baris `samvada_contexts` menjadi data panel konteks.
 *
 * Jenis konteks tanpa provider tetap tampil sebagai kartu kosong supaya
 * petugas tahu ada tautan yang belum bisa dibaca.
 */
final class ContextResolver
{
    public function __construct(private readonly ContextRegistry $registry) {}

    /** @return array<int, ContactContext> */
    public function resolve(Conversation $conversation): array
    {
        return $conversation->contexts
            ->map(fn (Context $context) => $this->resolveType($context->context_type, (string) $context->context_id))
            ->all();
    }

    /**
     * Dipanggil panel konteks secara lazy: query domain baru terjadi saat
     * petugas meminta detail, bukan saat percakapan dirender.
     */
    public function resolveType(string $type, string $id): ContactContext
    {
        $provider = $this->registry->provider($type);

        if ($provider === null) {
            return new ContactContext(
                source: Str::headline($type),
                emptyMessage: __('Data terkait tidak tersedia.'),
            );
        }

        try {
            $resolved = $provider->resolve($id);
        } catch (Throwable $e) {
            // Panel konteks tidak boleh menjatuhkan halaman chat.
            report($e);
            $resolved = null;
        }

        return $resolved ?? new ContactContext(
            source: $provider->source(),
            emptyMessage: __('Data terkait tidak tersedia.'),
        );
    }

    /**
     * Penanda warna per percakapan dari provider yang mendukung.
     *
     * Satu query per jenis konteks untuk seluruh daftar chat, bukan satu query
     * per baris.
     *
     * @param  Collection<int, Conversation>  $conversations
     * @return array<string, list<array{class: string, label: string}>>
     */
    public function badges(Collection $conversations): array
    {
        $idsByType = [];

        foreach ($conversations as $conversation) {
            foreach ($conversation->contexts as $context) {
                $idsByType[(string) $context->context_type][] = (string) $context->context_id;
            }
        }

        $resolved = [];

        foreach ($idsByType as $type => $ids) {
            $provider = $this->registry->provider($type);

            if (! $provider instanceof ContextBadges) {
                continue;
            }

            try {
                $resolved[$type] = $provider->badges(array_values(array_unique($ids)));
            } catch (Throwable $e) {
                // Daftar chat tidak boleh jatuh karena satu provider.
                report($e);
            }
        }

        $badges = [];

        foreach ($conversations as $conversation) {
            $chips = [];

            foreach ($conversation->contexts as $context) {
                foreach ($resolved[(string) $context->context_type][(string) $context->context_id] ?? [] as $chip) {
                    // Chip hanya berwarna, jadi warna kembar tidak perlu diulang.
                    $chips[$chip['class']] = $chip;
                }
            }

            if ($chips !== []) {
                $badges[(string) $conversation->getKey()] = array_slice(array_values($chips), 0, 3);
            }
        }

        return $badges;
    }
}
