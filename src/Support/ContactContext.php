<?php

namespace Bale\Samvada\Support;

/**
 * Data yang ditampilkan di panel konteks inbox.
 *
 * `name` null berarti konteks dikenali tetapi datanya tidak tersedia; panel
 * tetap ditampilkan supaya petugas tahu ada tautan yang belum bisa dibaca.
 */
final class ContactContext
{
    /**
     * @param  array<string, string>  $fields  label => nilai
     * @param  array<int, array{label: string, url?: string, action?: string, tone?: string}>  $actions  tautan atau aksi yang dijalankan provider
     */
    public function __construct(
        public readonly string $source,
        public readonly ?string $name = null,
        public readonly ?string $caption = null,
        /** Token warna badge caption: teal, amber, rose, gray. */
        public readonly string $captionTone = 'gray',
        public readonly array $fields = [],
        public readonly array $actions = [],
        public readonly ?string $emptyMessage = null,
    ) {}

    public function matched(): bool
    {
        return $this->name !== null;
    }
}
