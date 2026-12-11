<?php

use App\Models\User;
use Bale\Frasasti\Models\Aduan;
use Bale\Frasasti\Models\AduanCategory;
use Bale\Samvada\Contracts\ContextBadges;
use Bale\Samvada\Contracts\ContextProvider;
use Bale\Samvada\Models\Conversation;
use Bale\Samvada\SamvadaServiceProvider;
use Bale\Samvada\Services\ContextRegistry;
use Bale\Samvada\Services\ContextResolver;
use Bale\Samvada\Services\ConversationService;
use Bale\Samvada\Support\ContactContext;
use Spatie\Permission\Models\Permission;
use Tests\Concerns\RefreshTestDatabaseSafely;

uses(RefreshTestDatabaseSafely::class);

beforeEach(function () {
    $this->app->register(SamvadaServiceProvider::class);

    config()->set('samvada.index_key', 'kunci-index-test-samvada');

    $this->conversation = app(ConversationService::class)->forPhone('081234567890');
});

function samvadaFakeProvider(?ContactContext $context = null, ?Throwable $error = null): ContextProvider
{
    return new class($context, $error) implements ContextProvider
    {
        public function __construct(
            private readonly ?ContactContext $context,
            private readonly ?Throwable $error,
        ) {}

        public function type(): string
        {
            return 'fake_thing';
        }

        public function source(): string
        {
            return 'Sumber Uji';
        }

        public function resolve(string $id): ?ContactContext
        {
            if ($this->error !== null) {
                throw $this->error;
            }

            return $this->context;
        }

        public function phoneLinks(): iterable
        {
            yield '1' => '6281234567890';
        }
    };
}

it('mendaftarkan provider aduan dan pengajuan ke registry Samvada', function () {
    $registry = app(ContextRegistry::class);

    expect($registry->provider('frasasti_aduan'))->not->toBeNull()
        ->and($registry->provider('rakaca_submission'))->not->toBeNull();
});

it('merender konteks dari provider yang terdaftar', function () {
    app(ContextRegistry::class)->register(samvadaFakeProvider(
        new ContactContext(source: 'Sumber Uji', name: 'DATA-1')
    ));

    $this->conversation->contexts()->create([
        'context_type' => 'fake_thing',
        'context_id' => '42',
    ]);

    $contexts = app(ContextResolver::class)->resolve($this->conversation->fresh());

    expect($contexts)->toHaveCount(1)
        ->and($contexts[0]->source)->toBe('Sumber Uji')
        ->and($contexts[0]->name)->toBe('DATA-1')
        ->and($contexts[0]->matched())->toBeTrue();
});

it('menampilkan kartu kosong untuk tipe konteks tanpa provider', function () {
    $this->conversation->contexts()->create([
        'context_type' => 'mystery_thing',
        'context_id' => '42',
    ]);

    $contexts = app(ContextResolver::class)->resolve($this->conversation->fresh());

    expect($contexts)->toHaveCount(1)
        ->and($contexts[0]->source)->toBe('Mystery Thing')
        ->and($contexts[0]->matched())->toBeFalse();
});

it('tetap menampilkan kartu provider walau resolve gagal', function () {
    app(ContextRegistry::class)->register(samvadaFakeProvider(error: new RuntimeException('boom')));

    $this->conversation->contexts()->create([
        'context_type' => 'fake_thing',
        'context_id' => '42',
    ]);

    $contexts = app(ContextResolver::class)->resolve($this->conversation->fresh());

    expect($contexts)->toHaveCount(1)
        ->and($contexts[0]->source)->toBe('Sumber Uji')
        ->and($contexts[0]->matched())->toBeFalse()
        ->and($contexts[0]->emptyMessage)->not->toBeNull();
});

it('menampilkan kartu kosong bila data provider sudah tidak ada', function () {
    app(ContextRegistry::class)->register(samvadaFakeProvider());

    $this->conversation->contexts()->create([
        'context_type' => 'fake_thing',
        'context_id' => '42',
    ]);

    $contexts = app(ContextResolver::class)->resolve($this->conversation->fresh());

    expect($contexts)->toHaveCount(1)
        ->and($contexts[0]->source)->toBe('Sumber Uji')
        ->and($contexts[0]->matched())->toBeFalse();
});

function samvadaFakeBadgeProvider(array $badges): ContextProvider
{
    return new class($badges) implements ContextBadges, ContextProvider
    {
        public function __construct(private readonly array $badges) {}

        public function type(): string
        {
            return 'fake_thing';
        }

        public function source(): string
        {
            return 'Sumber Uji';
        }

        public function resolve(string $id): ?ContactContext
        {
            return null;
        }

        public function phoneLinks(): iterable
        {
            yield '1' => '6281234567890';
        }

        public function badges(array $ids): array
        {
            return array_intersect_key($this->badges, array_flip($ids));
        }
    };
}

it('mengumpulkan penanda warna per percakapan tanpa mengulang warna kembar', function () {
    app(ContextRegistry::class)->register(samvadaFakeBadgeProvider([
        '42' => [['class' => 'bg-sky-500', 'label' => 'Layanan A']],
        '43' => [['class' => 'bg-sky-500', 'label' => 'Layanan B']],
    ]));

    foreach (['42', '43'] as $id) {
        $this->conversation->contexts()->create([
            'context_type' => 'fake_thing',
            'context_id' => $id,
        ]);
    }

    $badges = app(ContextResolver::class)->badges(
        Conversation::query()->with('contexts')->get()
    );

    expect($badges)->toHaveCount(1)
        ->and($badges[$this->conversation->getKey()])->toHaveCount(1)
        ->and($badges[$this->conversation->getKey()][0]['class'])->toBe('bg-sky-500');
});

it('membatasi penanda warna menjadi tiga per percakapan', function () {
    $badges = [];

    foreach (range(1, 4) as $i) {
        $badges[(string) $i] = [['class' => 'bg-tone-'.$i, 'label' => 'Layanan '.$i]];

        $this->conversation->contexts()->create([
            'context_type' => 'fake_thing',
            'context_id' => (string) $i,
        ]);
    }

    app(ContextRegistry::class)->register(samvadaFakeBadgeProvider($badges));

    $result = app(ContextResolver::class)->badges(
        Conversation::query()->with('contexts')->get()
    );

    expect($result[$this->conversation->getKey()])->toHaveCount(3);
});

it('tidak memberi penanda untuk provider tanpa dukungan warna', function () {
    app(ContextRegistry::class)->register(samvadaFakeProvider());

    $this->conversation->contexts()->create([
        'context_type' => 'fake_thing',
        'context_id' => '42',
    ]);

    expect(app(ContextResolver::class)->badges(
        Conversation::query()->with('contexts')->get()
    ))->toBe([]);
});

it('memberi penanda aduan hanya selama aduan belum selesai', function () {
    $category = AduanCategory::factory()->create();
    $aduan = Aduan::factory()->create([
        'wa_number' => '6281234567890',
        'aduan_category_id' => $category->id,
        'status' => 'pending',
    ]);

    app(ConversationService::class)->link('frasasti_aduan', $aduan->getKey(), '6281234567890');

    $conversations = Conversation::query()->with('contexts')->get();
    $chips = app(ContextResolver::class)->badges($conversations)[$this->conversation->getKey()];

    expect($chips)->toHaveCount(1)
        ->and($chips[0]['class'])->toContain('border-teal-500')
        ->and($chips[0]['label'])->toContain('Aduan');

    $aduan->update(['status' => 'done']);

    expect(app(ContextResolver::class)->badges($conversations))->toBe([]);
});

it('menyembunyikan aksi aduan dari pengguna tanpa izin', function () {
    $category = AduanCategory::factory()->create();
    $aduan = Aduan::factory()->create([
        'wa_number' => '6281234567890',
        'aduan_category_id' => $category->id,
    ]);

    app(ConversationService::class)->link('frasasti_aduan', $aduan->getKey(), '6281234567890');

    $contexts = app(ContextResolver::class)->resolve($this->conversation->fresh());

    expect($contexts)->toHaveCount(1)
        ->and($contexts[0]->name)->toBe((string) $aduan->ref_code)
        ->and($contexts[0]->actions)->toBe([]);
});

it('menampilkan aksi buka aduan untuk petugas berizin', function () {
    Permission::firstOrCreate(['name' => 'aduan.update', 'guard_name' => 'web']);

    $category = AduanCategory::factory()->create();
    $aduan = Aduan::factory()->create([
        'wa_number' => '6281234567890',
        'aduan_category_id' => $category->id,
    ]);

    app(ConversationService::class)->link('frasasti_aduan', $aduan->getKey(), '6281234567890');

    $user = User::factory()->create();
    $user->givePermissionTo('aduan.update');
    $this->actingAs($user);

    $contexts = app(ContextResolver::class)->resolve($this->conversation->fresh());

    // Satu tautan buka + dua tombol cepat (pending: Proses, Selesai).
    expect($contexts[0]->actions)->toHaveCount(3)
        ->and($contexts[0]->actions[0]['url'])->toContain('aduan-masuk')
        ->and($contexts[0]->actions[1]['action'])->toBe('process')
        ->and($contexts[0]->actions[2]['action'])->toBe('done');
});
