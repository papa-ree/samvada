<?php

use App\Models\User;
use Bale\Frasasti\Models\AduanCategory;
use Bale\Frasasti\Services\AduanService;
use Bale\Samvada\Enums\MessageDirection;
use Bale\Samvada\Enums\MessageVisibility;
use Bale\Samvada\Jobs\MarkConversationRead;
use Bale\Samvada\Jobs\SendMessage;
use Bale\Samvada\Livewire\Pages\Inbox\Index;
use Bale\Samvada\Models\Conversation;
use Bale\Samvada\Models\Message;
use Bale\Samvada\Services\ConversationService;
use Bale\Samvada\Support\Media;
use Bale\Wara\Models\WaraQuickReply;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Tests\Concerns\RefreshTestDatabaseSafely;

uses(RefreshTestDatabaseSafely::class);

require_once __DIR__.'/../helpers.php';

beforeEach(function () {
    samvadaSetup()->call($this);

    foreach (['samvada.read', 'samvada.reply'] as $permission) {
        Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
    }

    $this->user = User::factory()->create();
    $this->user->givePermissionTo(['samvada.read', 'samvada.reply']);

    Livewire::actingAs($this->user);
});

it('menampilkan percakapan tanpa konteks di daftar', function () {
    app(ConversationService::class)->forPhone('081234567890');

    Livewire::test(Index::class)
        ->assertSee('6281234567890');
});

it('membuka chat baru dari nomor WhatsApp yang diketik', function () {
    samvadaRoute(samvadaClient());
    samvadaSession();
    Http::fake([
        'gateway.test/user/check*' => Http::response([
            'results' => ['is_on_whatsapp' => true],
        ], 200),
    ]);

    Livewire::test(Index::class)
        ->set('newChatPhone', '0812 3456 7890')
        ->call('startConversation')
        ->assertHasNoErrors()
        ->assertSet('newChatPhone', '');

    $conversation = Conversation::query()->sole();

    expect($conversation->phone)->toBe('6281234567890');
});

it('menolak nomor WhatsApp tidak valid pada chat baru', function () {
    Livewire::test(Index::class)
        ->set('newChatPhone', 'bukan nomor')
        ->call('startConversation')
        ->assertHasErrors(['newChatPhone']);

    expect(Conversation::query()->count())->toBe(0);
});

it('menolak nomor yang tidak terdaftar di WhatsApp', function () {
    samvadaRoute(samvadaClient());
    samvadaSession();
    Http::fake([
        'gateway.test/user/check*' => Http::response([
            'results' => ['is_on_whatsapp' => false],
        ], 200),
    ]);

    Livewire::test(Index::class)
        ->set('newChatPhone', '081234567890')
        ->call('startConversation')
        ->assertHasErrors(['newChatPhone']);

    expect(Conversation::query()->count())->toBe(0);
});

it('menolak nomor di luar format 08 atau 628 dan lebih dari 14 digit', function () {
    foreach (['1234567890', '628123456789012'] as $phone) {
        Livewire::test(Index::class)
            ->set('newChatPhone', $phone)
            ->call('startConversation')
            ->assertHasErrors(['newChatPhone']);
    }

    expect(Conversation::query()->count())->toBe(0);
});

it('menyimpan status queued untuk balasan publik', function () {
    $conversation = app(ConversationService::class)->forPhone('081234567890');

    Livewire::test(Index::class)
        ->call('selectConversation', $conversation->getKey())
        ->set('reply', 'Sudah kami terima')
        ->call('sendReply')
        ->assertHasNoErrors();

    expect($conversation->messages()->sole()->status)->toBe(Message::STATUS_QUEUED);
});

it('mengantre balasan publik tanpa memanggil gateway langsung', function () {
    Queue::fake();
    $conversation = app(ConversationService::class)->forPhone('081234567890');

    Livewire::test(Index::class)
        ->call('selectConversation', $conversation->getKey())
        ->set('reply', 'Sudah kami terima')
        ->call('sendReply')
        ->assertHasNoErrors();

    $message = $conversation->messages()->sole();

    expect($message->direction->value)->toBe('out')
        ->and($message->visibility)->toBe(MessageVisibility::Reply)
        ->and($message->body)->toBe('Sudah kami terima')
        ->and($message->status)->toBe(Message::STATUS_QUEUED);

    Queue::assertPushed(SendMessage::class, fn ($job) => $job->messageId === $message->getKey());
    Http::assertNothingSent();
});

it('menyimpan catatan internal dengan visibility internal', function () {
    Queue::fake();
    $conversation = app(ConversationService::class)->forPhone('081234567890');

    Livewire::test(Index::class)
        ->call('selectConversation', $conversation->getKey())
        ->set('reply', 'Catatan operator')
        ->set('internal', true)
        ->call('sendReply')
        ->assertHasNoErrors();

    $message = $conversation->messages()->sole();

    expect($message->visibility)->toBe(MessageVisibility::Internal)
        ->and($message->status)->toBeNull();

    Queue::assertNotPushed(SendMessage::class);
});

it('menyimpan kutipan pada catatan internal tanpa mengirim ke gateway', function () {
    Queue::fake();
    $conversation = app(ConversationService::class)->forPhone('081234567890');
    $target = $conversation->messages()->create([
        'direction' => MessageDirection::In,
        'visibility' => MessageVisibility::Reply,
        'body' => 'Pertanyaan warga',
        'wara_message_id' => 'wamid-target',
    ]);

    Livewire::test(Index::class)
        ->call('selectConversation', $conversation->getKey())
        ->set('internal', true)
        ->call('startReply', $target->getKey())
        ->set('reply', 'Tindak lanjut internal')
        ->call('sendReply')
        ->assertHasNoErrors()
        ->assertSee('Pertanyaan warga');

    $note = $conversation->messages()->where('visibility', MessageVisibility::Internal->value)->sole();

    expect($note->reply_to_id)->toBe($target->getKey())
        ->and($note->status)->toBeNull();

    Queue::assertNotPushed(SendMessage::class);
});

it('mencari catatan internal lewat kata kunci', function () {
    $conversation = app(ConversationService::class)->forPhone('081234567890');
    $conversation->forceFill(['name' => 'Budi Santoso'])->save();

    $note = $conversation->messages()->create([
        'direction' => MessageDirection::Out,
        'visibility' => MessageVisibility::Internal,
        'body' => 'Warga minta dihubungi besok pagi',
    ]);
    $conversation->messages()->create([
        'direction' => MessageDirection::Out,
        'visibility' => MessageVisibility::Reply,
        'body' => 'Balasan publik biasa',
    ]);

    $component = Livewire::test(Index::class)
        ->set('searchScope', 'notes')
        ->set('search', 'dihubungi besok');

    expect($component->instance()->notes)->toHaveCount(1)
        ->and($component->instance()->notes->first()->getKey())->toBe($note->getKey());

    $component->assertSee('Budi Santoso')
        ->assertSee('Warga minta dihubungi besok pagi');
});

it('tidak menampilkan catatan internal saat kata kunci kosong', function () {
    $conversation = app(ConversationService::class)->forPhone('081234567890');
    $conversation->messages()->create([
        'direction' => MessageDirection::Out,
        'visibility' => MessageVisibility::Internal,
        'body' => 'Catatan tersimpan',
    ]);

    $component = Livewire::test(Index::class)
        ->set('searchScope', 'notes')
        ->set('search', '');

    expect($component->instance()->notes)->toHaveCount(0);
});

it('mencari pesan di dalam percakapan yang sedang dibuka saja', function () {
    $conversation = app(ConversationService::class)->forPhone('081234567890');
    $other = app(ConversationService::class)->forPhone('081298765432');

    $conversation->messages()->create([
        'direction' => MessageDirection::In,
        'visibility' => MessageVisibility::Reply,
        'body' => 'Rapat desa <script>alert(1)</script> besok',
    ]);
    $conversation->messages()->create([
        'direction' => MessageDirection::In,
        'visibility' => MessageVisibility::Reply,
        'body' => 'Pesan lain',
    ]);
    $other->messages()->create([
        'direction' => MessageDirection::In,
        'visibility' => MessageVisibility::Reply,
        'body' => 'Rapat desa di percakapan lain',
    ]);

    $component = Livewire::test(Index::class)
        ->call('selectConversation', $conversation->getKey())
        ->set('chatSearch', 'rapat')
        ->assertSee('1 pesan cocok')
        ->assertSeeHtml('data-samvada-match="1"')
        ->assertSeeHtml('<mark')
        ->assertDontSee('<script>', false);

    expect($component->viewData('matchCount'))->toBe(1);
});

it('mencari pesan lama di luar jendela awal 30 pesan', function () {
    $conversation = app(ConversationService::class)->forPhone('081234567890');

    $conversation->messages()->create([
        'direction' => MessageDirection::In,
        'visibility' => MessageVisibility::Reply,
        'body' => 'Kata langka di awal percakapan',
    ]);

    for ($i = 0; $i < 35; $i++) {
        $conversation->messages()->create([
            'direction' => MessageDirection::In,
            'visibility' => MessageVisibility::Reply,
            'body' => "Pesan rutin {$i}",
        ]);
    }

    $component = Livewire::test(Index::class)
        ->call('selectConversation', $conversation->getKey())
        ->set('chatSearch', 'langka');

    expect($component->viewData('matchCount'))->toBe(1)
        ->and($component->viewData('hasOlder'))->toBeFalse();
});

it('menampilkan centang terbaca untuk balasan yang dibaca', function () {
    $conversation = app(ConversationService::class)->forPhone('081234567890');
    $conversation->messages()->create([
        'direction' => MessageDirection::Out,
        'visibility' => MessageVisibility::Reply,
        'body' => 'Sudah dibaca',
        'status' => Message::STATUS_READ,
    ]);

    Livewire::test(Index::class)
        ->call('selectConversation', $conversation->getKey())
        ->assertSee('Dibaca')
        ->assertSee('text-sky-600');
});

it('menampilkan pengirim Bale di bawah bubble balasan keluar', function () {
    Queue::fake();

    $this->user->update(['name' => 'root']);

    $conversation = app(ConversationService::class)->forPhone('081234567890');

    Livewire::test(Index::class)
        ->call('selectConversation', $conversation->getKey())
        ->set('reply', 'Sudah kami terima')
        ->call('sendReply')
        ->assertHasNoErrors()
        ->assertSee('Dikirim oleh: root');

    expect($conversation->messages()->sole()->sender_name)->toBe('root');
});

it('menolak balasan pada percakapan grup', function () {
    $group = Conversation::query()->create([
        'group_jid' => '120363025982934543@g.us',
        'name' => 'Forum Bale',
        'type' => 'group',
    ]);

    Livewire::test(Index::class)
        ->call('selectConversation', $group->getKey())
        ->set('reply', 'Balasan grup')
        ->call('sendReply')
        ->assertHasErrors('reply');

    expect($group->messages()->count())->toBe(0);
});

it('menampilkan tombol coba lagi dan mengantre ulang pesan gagal', function () {
    Queue::fake();
    $conversation = app(ConversationService::class)->forPhone('081234567890');
    $message = $conversation->messages()->create([
        'direction' => MessageDirection::Out,
        'visibility' => MessageVisibility::Reply,
        'body' => 'Gagal terkirim',
        'status' => Message::STATUS_FAILED,
        'error' => 'Gateway menolak',
    ]);

    Livewire::test(Index::class)
        ->call('selectConversation', $conversation->getKey())
        ->assertSee('Coba lagi')
        ->call('retry', $message->getKey())
        ->assertDontSee('Coba lagi');

    expect($message->refresh()->status)->toBe(Message::STATUS_QUEUED)
        ->and($message->error)->toBeNull();

    Queue::assertPushed(SendMessage::class, fn ($job) => $job->messageId === $message->getKey());
});

it('tidak mengulang pesan yang tidak gagal', function () {
    Queue::fake();
    $conversation = app(ConversationService::class)->forPhone('081234567890');
    $message = $conversation->messages()->create([
        'direction' => MessageDirection::Out,
        'visibility' => MessageVisibility::Reply,
        'body' => 'Sudah terkirim',
        'status' => Message::STATUS_SENT,
    ]);

    Livewire::test(Index::class)
        ->call('selectConversation', $conversation->getKey())
        ->call('retry', $message->getKey());

    expect($message->refresh()->status)->toBe(Message::STATUS_SENT);
    Queue::assertNotPushed(SendMessage::class);
});

it('menampilkan kutipan pada pesan masuk yang membalas pesan lain', function () {
    $conversation = app(ConversationService::class)->forPhone('081234567890');
    $quoted = $conversation->messages()->create([
        'direction' => MessageDirection::In,
        'visibility' => MessageVisibility::Reply,
        'body' => 'Pesan asal',
        'wara_message_id' => 'wamid-asal',
    ]);
    $conversation->messages()->create([
        'direction' => MessageDirection::In,
        'visibility' => MessageVisibility::Reply,
        'reply_to_id' => $quoted->getKey(),
        'body' => 'Balasan kontak',
        'wara_message_id' => 'wamid-balasan',
    ]);

    Livewire::test(Index::class)
        ->call('selectConversation', $conversation->getKey())
        ->assertSee('Pesan asal')
        ->assertSee('Balasan kontak')
        ->assertSee((string) $conversation->refresh()->phone);
});

it('memakai nama kontak pada kutipan balasan', function () {
    $conversation = app(ConversationService::class)->forPhone('081234567890');
    $conversation->forceFill(['name' => 'Budi Santoso'])->save();

    $quoted = $conversation->messages()->create([
        'direction' => MessageDirection::In,
        'visibility' => MessageVisibility::Reply,
        'body' => 'Pesan asal',
        'wara_message_id' => 'wamid-asal',
    ]);
    $conversation->messages()->create([
        'direction' => MessageDirection::In,
        'visibility' => MessageVisibility::Reply,
        'reply_to_id' => $quoted->getKey(),
        'body' => 'Balasan kontak',
        'wara_message_id' => 'wamid-balasan',
    ]);

    Livewire::test(Index::class)
        ->call('selectConversation', $conversation->getKey())
        ->assertSee('Budi Santoso')
        ->assertDontSee(__('Kontak'));
});

it('menyimpan target balasan dari percakapan yang sama', function () {
    Queue::fake();
    $conversation = app(ConversationService::class)->forPhone('081234567890');
    $target = $conversation->messages()->create([
        'direction' => MessageDirection::In,
        'visibility' => MessageVisibility::Reply,
        'body' => 'Pesan asal',
        'wara_message_id' => 'wamid-target',
    ]);

    Livewire::test(Index::class)
        ->call('selectConversation', $conversation->getKey())
        ->call('startReply', $target->getKey())
        ->assertSee('Membalas')
        ->assertSee('Pesan asal')
        ->set('reply', 'Balasan')
        ->call('sendReply')
        ->assertHasNoErrors();

    expect($conversation->messages()->where('direction', MessageDirection::Out->value)->sole()->reply_to_id)
        ->toBe($target->getKey());
});

it('menolak target balasan dari percakapan lain', function () {
    Queue::fake();
    $conversation = app(ConversationService::class)->forPhone('081234567890');
    $other = app(ConversationService::class)->forPhone('081298765432');
    $foreign = $other->messages()->create([
        'direction' => MessageDirection::In,
        'visibility' => MessageVisibility::Reply,
        'body' => 'Pesan lain',
        'wara_message_id' => 'wamid-foreign',
    ]);

    Livewire::test(Index::class)
        ->call('selectConversation', $conversation->getKey())
        ->call('startReply', $foreign->getKey())
        ->set('reply', 'Balasan')
        ->call('sendReply')
        ->assertHasNoErrors();

    expect($conversation->messages()->where('direction', MessageDirection::Out->value)->sole()->reply_to_id)
        ->toBeNull();
});

it('mengunggah foto sebagai media balasan', function () {
    Storage::fake(Media::disk());
    Queue::fake();
    $conversation = app(ConversationService::class)->forPhone('081234567890');

    Livewire::test(Index::class)
        ->call('selectConversation', $conversation->getKey())
        ->set('reply', 'Bukti foto')
        ->set('attachment', UploadedFile::fake()->image('bukti.jpg'))
        ->call('sendReply')
        ->assertHasNoErrors();

    $message = $conversation->messages()->sole();

    expect($message->mediaType())->toBe('image')
        ->and($message->media['status'])->toBe(Message::MEDIA_READY)
        ->and(Storage::disk(Media::disk())->exists($message->media['path']))->toBeTrue();

    Queue::assertPushed(SendMessage::class, fn ($job) => $job->messageId === $message->getKey());
});

it('menolak lampiran di luar allowlist', function () {
    Storage::fake(Media::disk());
    Queue::fake();
    $conversation = app(ConversationService::class)->forPhone('081234567890');

    Livewire::test(Index::class)
        ->call('selectConversation', $conversation->getKey())
        ->set('attachment', UploadedFile::fake()->create('modul.exe', 10))
        ->call('sendReply')
        ->assertHasErrors('attachment');

    expect($conversation->messages()->count())->toBe(0);
    Queue::assertNotPushed(SendMessage::class);
});

it('menampilkan foto dan dokumen tersimpan', function () {
    Storage::fake(Media::disk());
    $conversation = app(ConversationService::class)->forPhone('081234567890');

    $conversation->messages()->create([
        'direction' => MessageDirection::In,
        'visibility' => MessageVisibility::Reply,
        'media' => [
            'type' => 'image',
            'name' => 'foto.jpg',
            'mime' => 'image/jpeg',
            'size' => 3,
            'path' => 'samvada/x/foto.jpg',
            'status' => Message::MEDIA_READY,
        ],
    ]);

    $conversation->messages()->create([
        'direction' => MessageDirection::In,
        'visibility' => MessageVisibility::Reply,
        'media' => [
            'type' => 'document',
            'name' => 'laporan.pdf',
            'mime' => 'application/pdf',
            'size' => 3,
            'path' => 'samvada/x/laporan.pdf',
            'status' => Message::MEDIA_READY,
        ],
    ]);

    Livewire::test(Index::class)
        ->call('selectConversation', $conversation->getKey())
        ->assertSee('loading="lazy"', false)
        ->assertSee('foto.jpg')
        ->assertSee('laporan.pdf');
});

it('memuat pesan lama secara bertahap', function () {
    $conversation = app(ConversationService::class)->forPhone('081234567890');

    foreach (range(1, 35) as $index) {
        $conversation->messages()->create([
            'direction' => MessageDirection::In,
            'visibility' => MessageVisibility::Reply,
            'body' => 'Pesan '.str_pad((string) $index, 2, '0', STR_PAD_LEFT),
            'created_at' => now()->subMinutes(40 - $index),
        ]);
    }

    Livewire::test(Index::class)
        ->call('selectConversation', $conversation->getKey())
        ->assertSee('Tampilkan chat lama')
        ->assertDontSee('Pesan 01')
        ->call('loadOlder')
        ->assertDontSee('Tampilkan chat lama')
        ->assertSee('Pesan 01');
});

it('membatasi tampilan pada 200 pesan terbaru', function () {
    $conversation = app(ConversationService::class)->forPhone('081234567890');

    foreach (range(1, 210) as $index) {
        $conversation->messages()->create([
            'direction' => MessageDirection::In,
            'visibility' => MessageVisibility::Reply,
            'body' => 'Pesan '.str_pad((string) $index, 3, '0', STR_PAD_LEFT),
            'created_at' => now()->subMinutes(220 - $index),
        ]);
    }

    $component = Livewire::test(Index::class)
        ->call('selectConversation', $conversation->getKey());

    foreach (range(1, 7) as $ignored) {
        $component->call('loadOlder');
    }

    $component->assertSet('messageLimit', 200)
        ->assertSee('Pesan 210')
        ->assertSee('Pesan 011')
        ->assertDontSee('Pesan 010')
        ->assertDontSee('Tampilkan chat lama');
});

it('mengirim tanda dibaca untuk chat yang dibuka', function () {
    Queue::fake();
    $conversation = app(ConversationService::class)->forPhone('081234567890');
    $conversation->messages()->create([
        'direction' => MessageDirection::In,
        'visibility' => MessageVisibility::Reply,
        'body' => 'Pesan masuk',
        'wara_message_id' => 'wamid-in',
        'wara_device_id' => 'dev-1',
    ]);
    $conversation->forceFill(['unread_count' => 1])->save();

    Livewire::test(Index::class)
        ->call('selectConversation', $conversation->getKey());

    expect($conversation->refresh()->unread_count)->toBe(0);

    Queue::assertPushed(MarkConversationRead::class, fn ($job) => $job->waraMessageId === 'wamid-in'
        && $job->deviceId === 'dev-1');
});

it('menampilkan konteks aduan di panel kanan', function () {
    $aduan = app(AduanService::class)->store([
        'nama_lengkap' => 'Budi Santoso',
        'nip' => '123456781234567890',
        'wa_number' => '081234567890',
        'aduan_category_id' => AduanCategory::factory()->create()->id,
        'deskripsi' => 'Keluhan layanan TIK',
    ]);

    Livewire::test(Index::class)
        ->call('selectConversation', Conversation::query()->sole()->getKey())
        ->assertSee('Aduan Frasasti')
        ->assertSee($aduan->ref_code);
});

it('menampilkan chip warna konteks aduan di daftar percakapan', function () {
    app(AduanService::class)->store([
        'nama_lengkap' => 'Budi Santoso',
        'nip' => '123456781234567890',
        'wa_number' => '081234567890',
        'aduan_category_id' => AduanCategory::factory()->create()->id,
        'deskripsi' => 'Keluhan layanan TIK',
    ]);

    Livewire::test(Index::class)
        ->assertSee('border-teal-500');
});

it('menampilkan maksimal tiga data terkait terbaru dengan tombol lebih banyak', function () {
    $conversation = app(ConversationService::class)->forPhone('081234567890');

    foreach (range(1, 4) as $i) {
        $conversation->contexts()->create([
            'context_type' => 'contoh',
            'context_id' => (string) $i,
        ])->forceFill(['created_at' => now()->addSeconds($i)])->save();
    }

    Livewire::test(Index::class)
        ->call('selectConversation', $conversation->getKey())
        ->assertSet('contextLimit', 3)
        ->assertSee('Tampilkan lebih banyak')
        ->assertViewHas('contextRefs', fn (array $refs): bool => count($refs) === 3
            && array_column($refs, 'id') === ['4', '3', '2'])
        ->call('loadMoreContexts')
        ->assertSet('contextLimit', 6)
        ->assertDontSee('Tampilkan lebih banyak')
        ->assertViewHas('contextRefs', fn (array $refs): bool => count($refs) === 4);
});

it('menghapus pesan untuk saya menyisakan tombstone', function () {
    Storage::fake(Media::disk());
    $conversation = app(ConversationService::class)->forPhone('081234567890');
    $message = $conversation->messages()->create([
        'direction' => MessageDirection::In,
        'visibility' => MessageVisibility::Reply,
        'body' => 'Rahasia aduan',
        'media' => [
            'type' => 'image',
            'name' => 'bukti.jpg',
            'path' => 'samvada/x/bukti.jpg',
            'status' => Message::MEDIA_READY,
        ],
    ]);

    Storage::disk(Media::disk())->put($message->media['path'], 'isi');

    Livewire::test(Index::class)
        ->call('selectConversation', $conversation->getKey())
        ->call('deleteMessageForMe', $message->getKey())
        ->assertSee('Pesan ini telah dihapus.')
        ->assertDontSee('Rahasia aduan');

    expect($message->refresh()->status)->toBe(Message::STATUS_DELETED)
        ->and($message->body)->toBe('')
        ->and($message->media)->toBeNull()
        ->and(Storage::disk(Media::disk())->exists('samvada/x/bukti.jpg'))->toBeFalse();
});

it('menarik pesan keluar untuk semua orang', function () {
    Http::fake(['gateway.test/message/*/revoke' => Http::response(['status' => 'ok'], 200)]);
    $conversation = app(ConversationService::class)->forPhone('081234567890');
    $message = $conversation->messages()->create([
        'direction' => MessageDirection::Out,
        'visibility' => MessageVisibility::Reply,
        'body' => 'Salah kirim',
        'status' => Message::STATUS_SENT,
        'wara_message_id' => 'wamid-out',
        'wara_device_id' => 'dev-1',
    ]);

    Livewire::test(Index::class)
        ->call('selectConversation', $conversation->getKey())
        ->assertSee(__('Aksi pesan'))
        ->assertSee(__('Hapus untuk semua'))
        ->call('deleteMessageForEveryone', $message->getKey());

    expect($message->refresh()->status)->toBe(Message::STATUS_DELETED)
        ->and($message->body)->toBe('');

    Http::assertSent(fn ($request) => str_contains($request->url(), '/message/wamid-out/revoke'));
});

it('menolak penarikan pesan masuk', function () {
    Http::fake(['gateway.test/message/*/revoke' => Http::response(['status' => 'ok'], 200)]);
    $conversation = app(ConversationService::class)->forPhone('081234567890');
    $message = $conversation->messages()->create([
        'direction' => MessageDirection::In,
        'visibility' => MessageVisibility::Reply,
        'body' => 'Pesan warga',
        'status' => Message::STATUS_READ,
        'wara_message_id' => 'wamid-in',
        'wara_device_id' => 'dev-1',
    ]);

    Livewire::test(Index::class)
        ->call('selectConversation', $conversation->getKey())
        ->call('deleteMessageForEveryone', $message->getKey());

    expect($message->refresh()->status)->toBe(Message::STATUS_READ);

    Http::assertNothingSent();
});

it('menyajikan balasan cepat untuk operator yang berhak', function () {
    Permission::firstOrCreate(['name' => 'wara.quick_reply.read', 'guard_name' => 'web']);
    $this->user->givePermissionTo('wara.quick_reply.read');

    WaraQuickReply::query()->create([
        'shortcut' => 'salam',
        'body' => 'Halo, terima kasih sudah menghubungi kami.',
    ]);

    Livewire::test(Index::class)
        ->assertViewHas('quickReplies', fn (array $replies) => count($replies) === 1
            && $replies[0]['shortcut'] === 'salam'
            && $replies[0]['preview'] === 'Halo, terima kasih sudah menghubungi kami.');
});

it('menyembunyikan balasan cepat tanpa izin wara', function () {
    WaraQuickReply::query()->create([
        'shortcut' => 'salam',
        'body' => 'Halo.',
    ]);

    Livewire::test(Index::class)
        ->assertViewHas('quickReplies', fn (array $replies) => $replies === []);
});

it('menyembunyikan balasan cepat tanpa izin membalas', function () {
    $this->user->revokePermissionTo('samvada.reply');
    Permission::firstOrCreate(['name' => 'wara.quick_reply.read', 'guard_name' => 'web']);
    $this->user->givePermissionTo('wara.quick_reply.read');

    WaraQuickReply::query()->create([
        'shortcut' => 'salam',
        'body' => 'Halo.',
    ]);

    Livewire::test(Index::class)
        ->assertViewHas('quickReplies', fn (array $replies) => $replies === []);
});
