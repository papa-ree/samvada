<?php

use Bale\Samvada\Contracts\ContextActions;
use Bale\Samvada\Contracts\ContextProvider;
use Bale\Samvada\Livewire\SharedComponents\ContextCard;
use Bale\Samvada\SamvadaServiceProvider;
use Bale\Samvada\Services\ContextRegistry;
use Bale\Samvada\Support\ContactContext;
use Livewire\Livewire;

class SamvadaCardFakeProvider implements ContextActions, ContextProvider
{
    public int $resolves = 0;

    public int $performs = 0;

    public function type(): string
    {
        return 'fake_card';
    }

    public function source(): string
    {
        return 'Sumber Uji';
    }

    public function resolve(string $id): ?ContactContext
    {
        $this->resolves++;

        return new ContactContext(source: 'Sumber Uji', name: 'DATA-'.$id);
    }

    public function perform(string $id, string $action): ?ContactContext
    {
        $this->performs++;

        return new ContactContext(source: 'Sumber Uji', name: 'DATA-'.$action);
    }

    public function phoneLinks(): iterable
    {
        yield '1' => '6281234567890';
    }
}

beforeEach(function () {
    $this->app->register(SamvadaServiceProvider::class);

    $this->provider = new SamvadaCardFakeProvider;
    $this->app->make(ContextRegistry::class)->register($this->provider);
});

it('tidak memuat data domain sebelum diminta', function () {
    Livewire::test(ContextCard::class, ['type' => 'fake_card', 'contextId' => '42'])
        ->assertSee('Sumber Uji')
        ->assertDontSee('DATA-42');

    expect($this->provider->resolves)->toBe(0);
});

it('memuat data domain sekali saat diminta', function () {
    Livewire::test(ContextCard::class, ['type' => 'fake_card', 'contextId' => '42'])
        ->call('load')
        ->assertSee('DATA-42');

    expect($this->provider->resolves)->toBe(1);
});

it('menjalankan aksi lewat provider dan memperbarui kartu', function () {
    Livewire::test(ContextCard::class, ['type' => 'fake_card', 'contextId' => '42'])
        ->call('load')
        ->call('runAction', 'process')
        ->assertSee('DATA-process')
        ->assertDispatched('toast');

    expect($this->provider->performs)->toBe(1);
});
