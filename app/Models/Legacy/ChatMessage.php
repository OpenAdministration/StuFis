<?php

namespace App\Models\Legacy;

use App\Models\Enums\ChatMessageType;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * App\Models\Legacy\ChatMessage
 *
 * @property int $id
 * @property int $target_id
 * @property string $target
 * @property string $timestamp
 * @property string $creator
 * @property string $creator_alias
 * @property string $text
 * @property int $type
 *
 * @method static Builder|ChatMessage newModelQuery()
 * @method static Builder|ChatMessage newQuery()
 * @method static Builder|ChatMessage query()
 * @method static Builder|ChatMessage whereCreator($value)
 * @method static Builder|ChatMessage whereCreatorAlias($value)
 * @method static Builder|ChatMessage whereId($value)
 * @method static Builder|ChatMessage whereTarget($value)
 * @method static Builder|ChatMessage whereTargetId($value)
 * @method static Builder|ChatMessage whereText($value)
 * @method static Builder|ChatMessage whereTimestamp($value)
 * @method static Builder|ChatMessage whereType($value)
 *
 * @mixin \Eloquent
 */
#[Fillable(['target_id', 'target', 'timestamp', 'creator', 'creator_alias', 'text', 'type',
    'content',
])]
#[Table(name: 'comments')]
#[WithoutTimestamps]
class ChatMessage extends Model
{
    #[\Override]
    protected function casts(): array
    {
        return [
            'timestamp' => 'datetime',
            'type' => ChatMessageType::class,
            'text' => 'encrypted',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creator', 'username');
    }
}
