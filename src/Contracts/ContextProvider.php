<?php

namespace Bale\Samvada\Contracts;

use Bale\Samvada\Support\ContactContext;

/**
 * Sumber konteks untuk panel "Terkait" di inbox.
 *
 * Package pemilik domain mendaftarkan implementasi ini agar Samvada tidak
 * perlu mengetahui model, route, atau izin package tersebut.
 */
interface ContextProvider
{
    /** Kunci yang dipakai di kolom `samvada_contexts.context_type`. */
    public function type(): string;

    /** Nama sumber yang tampil di kartu panel. */
    public function source(): string;

    /** Konteks untuk satu id; null bila datanya sudah tidak ada. */
    public function resolve(string $id): ?ContactContext;

    /**
     * Pasangan id => nomor WhatsApp untuk backfill tautan percakapan lama.
     *
     * @return iterable<string, string>
     */
    public function phoneLinks(): iterable;
}
