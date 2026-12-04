<?php

namespace Bale\Samvada\Services;

use Bale\Samvada\Models\Context;
use Bale\Samvada\Models\Conversation;
use Bale\Samvada\Support\ContactContext;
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
}
