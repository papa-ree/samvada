<?php

namespace Bale\Samvada\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Conversation extends Model
{
    use HasUuids;

    protected $table = 'samvada_conversations';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'phone_hash',
        'phone',
        'group_jid',
        'name',
        'type',
        'last_message_at',
        'unread_count',
    ];

    protected $casts = [
        'phone' => 'encrypted',
        'last_message_at' => 'datetime:d M Y H:i',
        'unread_count' => 'integer',
    ];

    /** @return HasMany<Message, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(Message::class, 'conversation_id');
    }

    /** @return HasMany<Context, $this> */
    public function contexts(): HasMany
    {
        return $this->hasMany(Context::class, 'conversation_id');
    }
}
