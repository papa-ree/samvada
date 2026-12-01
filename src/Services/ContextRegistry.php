<?php

namespace Bale\Samvada\Services;

use Bale\Samvada\Contracts\ContextProvider;

/**
 * Daftar provider konteks, dikunci per `context_type`.
 *
 * Package landlord mendaftar saat booting; Samvada hanya membaca daftar ini,
 * jadi package baru tidak perlu mengubah kode Samvada.
 */
class ContextRegistry
{
    /** @var array<string, ContextProvider> */
    protected array $providers = [];

    public function register(ContextProvider $provider): void
    {
        $this->providers[$provider->type()] = $provider;
    }

    public function provider(string $type): ?ContextProvider
    {
        return $this->providers[$type] ?? null;
    }

    /** @return array<string, ContextProvider> */
    public function all(): array
    {
        return $this->providers;
    }
}
