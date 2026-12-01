<?php

use Bale\Samvada\SamvadaServiceProvider;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Tests\Concerns\RefreshTestDatabaseSafely;

uses(RefreshTestDatabaseSafely::class);

beforeEach(function () {
    $this->app->register(SamvadaServiceProvider::class);
});

it('samvada:install bisa dijalankan dua kali', function () {
    $this->artisan('samvada:install')->assertSuccessful();
    $this->artisan('samvada:install')->assertSuccessful();

    foreach (['samvada_conversations', 'samvada_messages', 'samvada_contexts'] as $table) {
        expect(Schema::hasTable($table))->toBeTrue();
    }

    foreach (['samvada.read', 'samvada.reply'] as $permission) {
        expect(Permission::query()->where('name', $permission)->exists())->toBeTrue();
    }
});
