<?php

use App\Models\User;
use Bale\Core\Models\UserProfile;
use Bale\Samvada\Models\Conversation;
use Bale\Samvada\SamvadaServiceProvider;
use Bale\Samvada\Services\ContextResolver;
use Bale\Samvada\Services\ConversationService;
use Illuminate\Support\Str;
use Paparee\Rakaca\Enums\SubmissionStatus;
use Paparee\Rakaca\Models\Form;
use Paparee\Rakaca\Models\RakacaService;
use Paparee\Rakaca\Models\RakacaSubmission;
use Spatie\Permission\Models\Permission;
use Tests\Concerns\RefreshTestDatabaseSafely;

uses(RefreshTestDatabaseSafely::class);

beforeEach(function () {
    $this->app->register(SamvadaServiceProvider::class);

    config()->set('samvada.index_key', 'kunci-index-test-samvada');
});

function rakacaSubmissionFor(User $user, string $phone, string $code = 'SUB-SAMVADA'): RakacaSubmission
{
    UserProfile::create([
        'user_uuid' => $user->uuid,
        'phone' => $phone,
    ]);

    $service = RakacaService::create([
        'id' => (string) Str::uuid(),
        'name' => 'Layanan Samvada',
        'slug' => 'layanan-samvada',
        'actived' => true,
    ]);

    $form = Form::create([
        'id' => (string) Str::uuid(),
        'rakaca_service_id' => $service->id,
        'name' => 'Form Samvada',
        'slug' => 'form-samvada',
        'meta' => ['fields' => []],
        'response_form_schema' => [],
        'actived' => true,
    ]);

    return RakacaSubmission::create([
        'user_uuid' => $user->uuid,
        'rakaca_form_id' => $form->id,
        'code' => $code,
        'status' => SubmissionStatus::MenungguBerkas->value,
        'items' => [],
    ]);
}

it('men-seed percakapan saat pengajuan rakaca baru dibuat', function () {
    $user = User::factory()->create();
    $submission = rakacaSubmissionFor($user, '081234567890');

    $conversation = Conversation::query()
        ->where('phone_hash', app(ConversationService::class)->index('081234567890'))
        ->first();

    $bodies = $conversation?->messages()->get()->map(fn ($message) => $message->body);

    expect($conversation)->not->toBeNull()
        ->and($conversation->contexts()->where('context_type', 'rakaca_submission')->where('context_id', $submission->getKey())->exists())->toBeTrue()
        ->and($bodies?->contains('Pengajuan '.$submission->code.' diterima.'))->toBeTrue();
});

it('merender tautan detail pengajuan untuk petugas berizin', function () {
    $user = User::factory()->create();
    rakacaSubmissionFor($user, '081234567890');

    Permission::firstOrCreate(['name' => 'submission.read', 'guard_name' => 'web']);
    $user->givePermissionTo('submission.read');
    $this->actingAs($user);

    $conversation = Conversation::query()
        ->where('phone_hash', app(ConversationService::class)->index('081234567890'))
        ->first();

    $contexts = app(ContextResolver::class)->resolve($conversation);

    expect($contexts)->toHaveCount(1)
        ->and($contexts[0]->name)->toBe('SUB-SAMVADA')
        ->and($contexts[0]->actions)->toHaveCount(1)
        ->and($contexts[0]->actions[0]['url'])->toContain('/detail');
});

it('menyembunyikan tautan pengajuan tanpa izin submission.read', function () {
    $user = User::factory()->create();
    rakacaSubmissionFor($user, '081234567890');

    $conversation = Conversation::query()
        ->where('phone_hash', app(ConversationService::class)->index('081234567890'))
        ->first();

    $contexts = app(ContextResolver::class)->resolve($conversation);

    expect($contexts)->toHaveCount(1)
        ->and($contexts[0]->actions)->toBe([]);
});
