<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'slug',
    'label',
    'label_additional',
    'hint_text',
    'placeholder',
    'sort_order',
    'is_active',
])]
class LegalBasis extends Model
{
    #[\Override]
    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function ordered($query)
    {
        return $query->orderBy('sort_order');
    }

    /**
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function active($query)
    {
        return $query->where('is_active', true);
    }

    public function hasAdditionalField(): bool
    {
        return ! empty($this->label_additional);
    }

    public function hasHintText(): bool
    {
        return ! empty($this->hint_text);
    }
}
