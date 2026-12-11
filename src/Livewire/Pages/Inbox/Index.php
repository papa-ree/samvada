<?php

namespace Bale\Samvada\Livewire\Pages\Inbox;

use Bale\Samvada\Enums\MessageDirection;
use Bale\Samvada\Enums\MessageVisibility;
use Bale\Samvada\Jobs\MarkConversationRead;
use Bale\Samvada\Jobs\SendMessage;
use Bale\Samvada\Jobs\SyncConversationNames;
use Bale\Samvada\Models\Context;
use Bale\Samvada\Models\Conversation;
use Bale\Samvada\Models\Message;
use Bale\Samvada\Services\ContextResolver;
use Bale\Samvada\Services\ConversationService;
use Bale\Samvada\Support\Media;
use Bale\Wara\Facades\Wara;
use Bale\Wara\Models\WaraClient;
use Bale\Wara\Models\WaraQuickReply;
use Bale\Wara\Models\WaraRoute;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Throwable;

#[Layout('core::layouts.app')]
#[Title('Inbox')]
class Index extends Component
{
    use AuthorizesRequests;
    use WithFileUploads;

    #[Url(as: 'conversation')]
    public ?string $conversationId = null;

    public string $reply = '';

    public ?string $replyToId = null;

    public bool $internal = false;

    /** Nomor yang diketik pada form "Chat baru" di daftar percakapan. */
    public string $newChatPhone = '';

    /** Jumlah kartu data terkait yang dirender; "lebih banyak" menaikkannya. */
    public int $contextLimit = 3;

    public string $search = '';

    /** `conversations` mencari nama chat; `notes` mencari isi catatan internal. */
    public string $searchScope = 'conversations';

    /** Kata kunci pencarian di dalam percakapan yang sedang dibuka. */
    public string $chatSearch = '';

    /** Jumlah pesan terbaru yang dirender; dinaikkan oleh "Tampilkan chat lama". */
    public int $messageLimit = 30;

    /** Chat panjang tetap dibatasi 200 pesan terbaru agar render tidak membengkak. */
    protected const MESSAGE_CAP = 200;

    /** Catatan terakhir yang didekripsi untuk pencarian di memori. */
    protected const NOTE_SEARCH_LIMIT = 500;

    /** @var TemporaryUploadedFile|null */
    public $attachment = null;

    public function mount(): void
    {
        $this->authorize('samvada.read');

        if (Conversation::query()->whereNull('name')->exists()) {
            SyncConversationNames::dispatch();
        }
    }

    public function selectConversation(string $conversationId): void
    {
        $this->authorize('samvada.read');

        $conversation = Conversation::query()->findOrFail($conversationId);

        $this->conversationId = $conversation->getKey();
        $this->reset(['reply', 'internal', 'replyToId', 'attachment', 'chatSearch']);
        $this->resetErrorBag();
        $this->messageLimit = 30;
        $this->contextLimit = 3;
    }

    public function loadMoreContexts(): void
    {
        $this->authorize('samvada.read');

        $this->contextLimit += 3;
    }

    /**
     * Layani "Chat baru": buat percakapan untuk nomor yang diketik (bila belum
     * ada) lalu langsung buka. Nomor divalidasi lewat normalisasi Bale Core.
     */
    public function startConversation(): void
    {
        $this->authorize('samvada.read');

        $conversations = app(ConversationService::class);
        $phone = $conversations->normalize($this->newChatPhone);

        if ($phone === null) {
            $this->addError('newChatPhone', __('Nomor WhatsApp tidak valid.'));

            return;
        }

        $digits = preg_replace('/\D+/', '', $this->newChatPhone) ?? '';

        if (
            strlen($digits) > 14
            || (! str_starts_with($digits, '08') && ! str_starts_with($digits, '628'))
        ) {
            $this->addError('newChatPhone', __('Gunakan nomor 08 atau 628, maksimal 14 digit.'));

            return;
        }

        try {
            $client = WaraRoute::query()
                ->where('purpose', 'samvada')
                ->where('outbound_enabled', true)
                ->whereHas('client', function ($query): void {
                    $query->where('type', WaraClient::TYPE_SERVICE)
                        ->where('is_active', true);
                })
                ->sole()
                ->client;

            $registered = Wara::isOnWhatsApp($phone, 'samvada', null, $client);
        } catch (Throwable $e) {
            report($e);
            $this->addError('newChatPhone', __('Nomor belum bisa diperiksa. Coba lagi.'));

            return;
        }

        if (! $registered) {
            $this->addError('newChatPhone', __('Nomor tidak terdaftar di WhatsApp.'));

            return;
        }

        $conversation = $conversations->forPhone($phone);

        $this->reset('newChatPhone');
        $this->dispatch('samvada-chat-started', id: $conversation->getKey());
        $this->selectConversation($conversation->getKey());
    }

    public function loadOlder(): void
    {
        $this->authorize('samvada.read');

        if ($this->conversationId !== null) {
            $this->messageLimit = min(self::MESSAGE_CAP, $this->messageLimit + 30);
        }
    }

    public function startReply(string $messageId): void
    {
        $this->authorize('samvada.reply');

        $conversation = $this->active;

        if ($conversation === null || $conversation->type === 'group') {
            return;
        }

        $target = $this->messageForAction($messageId);

        $this->replyToId = $target !== null && ! $target->isDeleted() ? $target->getKey() : null;
    }

    public function cancelReply(): void
    {
        $this->replyToId = null;
    }

    public function retry(string $messageId): void
    {
        $this->authorize('samvada.reply');

        $conversation = $this->active;

        if ($conversation === null || $conversation->type === 'group') {
            return;
        }

        $message = $this->messageForAction($messageId);

        if (
            $message === null
            || $message->visibility !== MessageVisibility::Reply
            || $message->status !== Message::STATUS_FAILED
        ) {
            return;
        }

        $retried = Message::query()
            ->whereKey($message->getKey())
            ->where('status', Message::STATUS_FAILED)
            ->update([
                'status' => Message::STATUS_QUEUED,
                'error' => null,
                'updated_at' => now(),
            ]);

        if ($retried === 1) {
            SendMessage::dispatch($message->getKey());
        }
    }

    /**
     * "Hapus untuk saya": baris tetap ada untuk balasan dan audit, tetapi isi
     * serta medianya dikosongkan supaya tidak tampil lagi di Bale.
     */
    public function deleteMessageForMe(string $id): void
    {
        $this->authorize('samvada.reply');

        $message = $this->messageForAction($id);

        if ($message === null || $message->isDeleted()) {
            return;
        }

        $this->forgetMedia($message);

        $message->forceFill([
            'body' => '',
            'status' => Message::STATUS_DELETED,
            'media' => null,
        ])->save();

        if ($this->replyToId === $message->getKey()) {
            $this->replyToId = null;
        }

        $this->dispatch('toast', message: __('Pesan dihapus.'), type: 'success');
    }

    /**
     * "Hapus untuk semua": tarik pesan lewat WhatsApp lalu sisakan tombstone,
     * sehingga lawan bicara melihat "pesan ini telah dihapus".
     */
    public function deleteMessageForEveryone(string $id): void
    {
        $this->authorize('samvada.reply');

        $message = $this->messageForAction($id);

        if ($message === null || ! $message->canRevoke()) {
            return;
        }

        try {
            Wara::revokeMessage(
                (string) $message->wara_device_id,
                (string) $message->wara_message_id,
                (string) $message->conversation?->phone,
            );
        } catch (Throwable $e) {
            report($e);
            $this->dispatch('toast', message: __('Pesan gagal ditarik dari WhatsApp.'), type: 'error');

            return;
        }

        $this->forgetMedia($message);

        $message->forceFill([
            'body' => '',
            'status' => Message::STATUS_DELETED,
            'media' => null,
        ])->save();

        if ($this->replyToId === $message->getKey()) {
            $this->replyToId = null;
        }

        $this->dispatch('toast', message: __('Pesan ditarik untuk semua orang.'), type: 'success');
    }

    /** Hanya pesan di percakapan yang sedang dibuka; id dari luar ditolak. */
    protected function messageForAction(string $id): ?Message
    {
        if ($this->conversationId === null) {
            return null;
        }

        return Message::query()
            ->where('conversation_id', $this->conversationId)
            ->find($id);
    }

    protected function forgetMedia(Message $message): void
    {
        $path = $message->media['path'] ?? null;

        if (! is_string($path) || $path === '') {
            return;
        }

        try {
            Storage::disk(Media::disk())->delete($path);
        } catch (Throwable $e) {
            report($e);
        }
    }

    public function sendReply(?string $reply = null): void
    {
        $this->authorize('samvada.reply');

        // Alpine mengosongkan textarea lebih dulu untuk bubble optimistis,
        // jadi teksnya datang lewat parameter, bukan properti yang sudah kosong.
        if ($reply !== null) {
            $this->reply = $reply;
        }

        $this->validate([
            'reply' => ['nullable', 'string', 'max:5000'],
            'attachment' => [
                'nullable',
                'file',
                'max:'.intdiv(Media::maxBytes(), 1024),
                'mimes:'.implode(',', array_merge(...array_values(Media::EXTENSIONS))),
            ],
        ]);

        $conversation = $this->active;

        if ($conversation === null) {
            $this->addError('reply', __('Pilih percakapan terlebih dahulu.'));

            return;
        }

        // Grup hanya dibaca; pesan grup tidak pernah dibalas dari Bale.
        if ($conversation->type === 'group') {
            $this->addError('reply', __('Percakapan grup bersifat read-only.'));

            return;
        }

        $body = trim($this->reply);
        $type = $this->attachment
            ? Media::typeFor($this->attachment->getClientOriginalName())
            : null;

        if ($this->internal) {
            if ($this->attachment !== null) {
                $this->addError('attachment', __('Catatan internal tidak mendukung lampiran.'));

                return;
            }

            if ($body === '') {
                $this->addError('reply', __('Tulis catatan internal.'));

                return;
            }
        } elseif ($body === '' && $type === null) {
            $this->addError('reply', __('Tulis pesan atau lampirkan berkas.'));

            return;
        }

        if ($this->attachment !== null && $type === null) {
            $this->addError('attachment', __('Jenis berkas tidak didukung.'));

            return;
        }

        // Target balasan datang dari request: batasi ke percakapan ini agar ID
        // dari percakapan lain tidak ikut tersimpan. Catatan internal ikut
        // menyimpan kutipan walau tidak pernah dikirim ke WhatsApp.
        $replyTarget = $this->replyToId === null
            ? null
            : $this->messageForAction($this->replyToId);

        $message = DB::transaction(function () use ($conversation, $body, $replyTarget, $type): Message {
            $message = $conversation->messages()->create([
                'direction' => MessageDirection::Out,
                'reply_to_id' => $replyTarget !== null && ! $replyTarget->isDeleted()
                    ? $replyTarget->getKey()
                    : null,
                'visibility' => $this->internal ? MessageVisibility::Internal : MessageVisibility::Reply,
                'body' => $body,
                'sender_name' => auth()->user()?->name,
                'status' => $this->internal ? null : Message::STATUS_QUEUED,
                'media' => $type === null ? null : [
                    'type' => $type,
                    'name' => $this->attachment->getClientOriginalName(),
                    'status' => Message::MEDIA_PENDING,
                ],
            ]);

            $conversation->forceFill([
                'last_message_at' => $message->created_at,
                'unread_count' => 0,
            ])->save();

            return $message;
        });

        if ($this->attachment !== null && $type !== null) {
            // Salinan disimpan lebih dulu supaya riwayat tetap bisa diunduh
            // walau URL sementara untuk GOWA sudah kedaluwarsa.
            try {
                $stored = Media::save(
                    (string) file_get_contents($this->attachment->getRealPath()),
                    $message->getKey(),
                    $this->attachment->getClientOriginalName(),
                );
            } catch (Throwable $e) {
                report($e);

                $message->forceFill([
                    'status' => Message::STATUS_FAILED,
                    'error' => __('Lampiran gagal disimpan.'),
                ])->save();

                $this->addError('attachment', __('Lampiran gagal disimpan.'));

                return;
            }

            $message->forceFill(['media' => array_merge($message->media, [
                'path' => $stored['path'],
                'name' => $stored['name'],
                'mime' => $stored['mime'],
                'size' => $stored['size'],
                'status' => Message::MEDIA_READY,
            ])])->save();
        }

        if ($message->visibility === MessageVisibility::Reply) {
            SendMessage::dispatch($message->getKey());
        }

        $this->reset(['reply', 'internal', 'replyToId', 'attachment']);
    }

    public function getConversationsProperty()
    {
        return Conversation::query()
            ->with('contexts')
            ->when($this->search !== '', function ($query): void {
                $term = '%'.$this->search.'%';

                $query->where(function ($query) use ($term): void {
                    $query->where('name', 'like', $term)
                        ->orWhere('group_jid', 'like', $term);
                });
            })
            ->orderByDesc('last_message_at')
            ->limit(200)
            ->get();
    }

    /**
     * `body` tersimpan terenkripsi, jadi catatan dicari setelah dekripsi di
     * memori, bukan lewat LIKE pada kolom ciphertext.
     */
    public function getNotesProperty()
    {
        $term = trim($this->search);

        if ($term === '') {
            return collect();
        }

        // shortcut: hanya 500 catatan terbaru yang dipindai, upgrade ke blind
        // index bila catatan internal sudah jauh lebih banyak.
        return Message::query()
            ->with('conversation')
            ->whereHas('conversation')
            ->where('visibility', MessageVisibility::Internal->value)
            ->latest('created_at')
            ->limit(self::NOTE_SEARCH_LIMIT)
            ->get()
            ->filter(fn (Message $message): bool => Str::contains((string) $message->body, $term, true))
            ->take(50)
            ->values();
    }

    public function getActiveProperty(): ?Conversation
    {
        if ($this->conversationId === null) {
            return null;
        }

        return Conversation::query()->find($this->conversationId);
    }

    public function getReplyToProperty(): ?Message
    {
        if ($this->replyToId === null || $this->active === null) {
            return null;
        }

        return $this->messageForAction($this->replyToId);
    }

    /**
     * Chat yang sedang terbuka dianggap sudah dibaca, sama seperti WhatsApp
     * Web; percakapan aktif juga menjadi pemicu read receipt ke pelanggan.
     */
    protected function sendReadReceipt(Conversation $conversation): void
    {
        $latest = $conversation->messages()
            ->where('direction', MessageDirection::In)
            ->whereNotNull('wara_message_id')
            ->whereNotNull('wara_device_id')
            ->latest('created_at')
            ->first();

        if ($latest === null) {
            return;
        }

        MarkConversationRead::dispatch(
            (string) $latest->wara_device_id,
            (string) $latest->wara_message_id,
            (string) $conversation->phone,
        );
    }

    public function render()
    {
        $active = $this->active;

        if ($active !== null && $active->unread_count > 0) {
            $active->forceFill(['unread_count' => 0])->save();
            $this->sendReadReceipt($active);
        }

        $term = trim($this->chatSearch);

        // Saat mencari, seluruh jendela 200 pesan dimuat supaya hasil lama ikut
        // ketemu; tanpa kata kunci cukup jendela yang sedang dibuka.
        $limit = $term === '' ? $this->messageLimit : self::MESSAGE_CAP;

        $rows = $active
            ? $active->messages()->with('replyTo')
                ->orderByDesc('created_at')->orderByDesc('id')
                ->limit($limit + 1)
                ->get()
            : collect();

        $hasOlder = $term === ''
            && $rows->count() > $this->messageLimit
            && $this->messageLimit < self::MESSAGE_CAP;
        $messages = $rows->take($limit)->reverse()->values();

        // `body` terenkripsi, jadi pencocokan dilakukan setelah dekripsi.
        $matches = $term === ''
            ? collect()
            : $messages
                ->filter(fn (Message $message): bool => Str::contains((string) $message->body, $term, true))
                ->keyBy(fn (Message $message): string => (string) $message->getKey());

        // Data domain dimuat lazy oleh tiap kartu, bukan saat chat dirender.
        $contexts = $active !== null
            ? $active->contexts()->orderByDesc('created_at')->get()
            : collect();

        $contextRefs = $contexts
            ->take($this->contextLimit)
            ->map(fn (Context $context) => [
                'type' => (string) $context->context_type,
                'id' => (string) $context->context_id,
            ])->values()->all();

        $conversations = $this->conversations;

        return view('samvada::livewire.pages.inbox.index', [
            'active' => $active,
            'conversations' => $conversations,
            'badges' => app(ContextResolver::class)->badges($conversations),
            'messages' => $messages,
            'hasOlder' => $hasOlder,
            'contextRefs' => $contextRefs,
            'hasMoreContexts' => $contexts->count() > count($contextRefs),
            'chatTerm' => $term,
            'matches' => $matches,
            'matchCount' => $matches->count(),
            'quickReplies' => $this->quickReplies(),
        ]);
    }

    /**
     * Balasan cepat global yang boleh dipakai operator ini.
     *
     * Memakai balasan cepat butuh `samvada.reply` (kolom balasan) sekaligus
     * `wara.quick_reply.read`. Tabel dicek karena paket Wara bisa terpasang
     * tanpa migration-nya dijalankan.
     *
     * @return array<int, array{id: string, shortcut: string, preview: string, body: string}>
     */
    private function quickReplies(): array
    {
        $user = auth()->user();

        if ($user === null
            || ! $user->can('samvada.reply')
            || ! $user->can('wara.quick_reply.read')
            || ! Schema::hasTable('wara_quick_replies')) {
            return [];
        }

        return WaraQuickReply::query()
            ->orderBy('shortcut')
            ->limit(100)
            ->get()
            ->map(fn (WaraQuickReply $reply): array => [
                'id' => (string) $reply->getKey(),
                'shortcut' => (string) $reply->shortcut,
                'preview' => Str::limit(Str::squish((string) $reply->body), 80),
                'body' => (string) $reply->body,
            ])
            ->all();
    }

    /**
     * Sorot kata kunci di isi pesan. Teks di-escape lebih dulu agar markup
     * `<mark>` tidak membuka celah HTML injection dari isi pesan.
     */
    public function highlightChat(?string $text, string $term): string
    {
        $escaped = e((string) $text);

        if ($term === '') {
            return $escaped;
        }

        return preg_replace(
            '/'.preg_quote(e($term), '/').'/iu',
            '<mark class="rounded-sm bg-amber-200 px-0.5 text-gray-900 dark:bg-amber-400/40 dark:text-amber-50">$0</mark>',
            $escaped,
        ) ?? $escaped;
    }
}
