<?php

namespace Bale\Samvada\Models;

use Bale\Samvada\Casts\EncryptedBody;
use Bale\Samvada\Enums\MessageDirection;
use Bale\Samvada\Enums\MessageVisibility;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Message extends Model
{
    use HasUuids;

    public const STATUS_QUEUED = 'queued';

    public const STATUS_SENT = 'sent';

    public const STATUS_DELIVERED = 'delivered';

    public const STATUS_READ = 'read';

    public const STATUS_FAILED = 'failed';

    /** Tombstone: baris tetap ada untuk balasan dan audit, isi sudah dikosongkan. */
    public const STATUS_DELETED = 'deleted';

    public const MEDIA_PENDING = 'pending';

    public const MEDIA_READY = 'ready';

    public const MEDIA_FAILED = 'failed';

    protected $table = 'samvada_messages';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'conversation_id',
        'direction',
        'reply_to_id',
        'body',
        'sender_name',
        'visibility',
        'wara_message_id',
        'wara_device_id',
        'media',
        'status',
        'error',
    ];

    protected $casts = [
        'direction' => MessageDirection::class,
        'visibility' => MessageVisibility::class,
        'body' => EncryptedBody::class,
        'media' => 'array',
        'created_at' => 'datetime:d M Y H:i',
    ];

    /** @return BelongsTo<Conversation, $this> */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class, 'conversation_id');
    }

    /** @return BelongsTo<self, $this> */
    public function replyTo(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reply_to_id');
    }

    public function isOutgoing(): bool
    {
        return $this->direction === MessageDirection::Out;
    }

    public function isDeleted(): bool
    {
        return $this->status === self::STATUS_DELETED;
    }

    /** WhatsApp hanya mengizinkan penarikan pesan milik sendiri yang sudah terkirim. */
    public function canRevoke(): bool
    {
        return $this->isOutgoing()
            && $this->visibility === MessageVisibility::Reply
            && $this->wara_message_id !== null
            && $this->wara_device_id !== null
            && in_array($this->status, [self::STATUS_SENT, self::STATUS_DELIVERED, self::STATUS_READ], true);
    }

    public function hasMedia(): bool
    {
        return $this->mediaType() !== null;
    }

    public function isImage(): bool
    {
        return $this->mediaType() === 'image';
    }

    public function mediaType(): ?string
    {
        $type = $this->media['type'] ?? null;

        return is_string($type) && $type !== '' ? $type : null;
    }

    public function hasStoredMedia(): bool
    {
        return ($this->media['status'] ?? null) === self::MEDIA_READY
            && is_string($this->media['path'] ?? null)
            && $this->media['path'] !== '';
    }

    public function mediaLabel(): string
    {
        return match ($this->mediaType()) {
            'image' => __('Gambar'),
            'audio' => __('Audio'),
            'document' => $this->media['name'] ?? __('Dokumen'),
            default => __('Media'),
        };
    }
}
