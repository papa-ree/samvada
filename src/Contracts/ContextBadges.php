<?php

namespace Bale\Samvada\Contracts;

/**
 * Penanda warna ringkas pada daftar percakapan inbox.
 *
 * Provider mengembalikan class Tailwind lengkap karena Samvada tidak boleh
 * mengetahui palet package pemilik data. Dipisah dari `ContextProvider` agar
 * provider yang tidak punya warna tidak perlu mengimplementasikannya.
 */
interface ContextBadges
{
    /**
     * @param  array<int, string>  $ids
     * @return array<string, list<array{class: string, label: string}>> id konteks => penanda
     */
    public function badges(array $ids): array;
}
