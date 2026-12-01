<?php

use Bale\Frasasti\Models\Aduan;
use Bale\Frasasti\Models\AduanCategory;
use Bale\Samvada\Models\Conversation;
use Bale\Samvada\SamvadaServiceProvider;
use Bale\Samvada\Services\ConversationService;
use Tests\Concerns\RefreshTestDatabaseSafely;

uses(RefreshTestDatabaseSafely::class);

beforeEach(function () {
    $this->app->register(SamvadaServiceProvider::class);

    config()->set('samvada.index_key', 'kunci-index-test-samvada');

    $this->category = AduanCategory::factory()->create();
});

function samvadaAduan(string $phone, string $categoryId): Aduan
{
    return Aduan::factory()->create([
        'wa_number' => $phone,
        'aduan_category_id' => $categoryId,
    ]);
}

it('menautkan data lama ke percakapan yang sudah ada tanpa pesan sistem', function () {
    $conversation = app(ConversationService::class)->forPhone('081234567890');
    $aduan = samvadaAduan('6281234567890', $this->category->id);

    $this->artisan('samvada:link-contexts')->assertSuccessful();

    expect($conversation->contexts()
        ->where('context_type', 'frasasti_aduan')
        ->where('context_id', $aduan->getKey())
        ->exists())->toBeTrue()
        ->and($conversation->messages()->count())->toBe(0);
});

it('tidak membuat percakapan baru untuk nomor yang belum pernah menghubungi Bale', function () {
    samvadaAduan('6289999999999', $this->category->id);

    $this->artisan('samvada:link-contexts')->assertSuccessful();

    expect(Conversation::query()->count())->toBe(0);
});

it('dry-run menghitung tautan tanpa menulis apa pun', function () {
    $conversation = app(ConversationService::class)->forPhone('081234567890');
    samvadaAduan('6281234567890', $this->category->id);

    $this->artisan('samvada:link-contexts', ['--dry-run' => true])
        ->expectsOutputToContain('1 tautan akan dibuat')
        ->assertSuccessful();

    expect($conversation->contexts()->count())->toBe(0);

    $this->artisan('samvada:link-contexts')->assertSuccessful();

    expect($conversation->contexts()->count())->toBe(1);
});
