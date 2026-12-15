<?php

namespace App\Models;

use App\Casts\SafeEnumCast;
use App\Enums\AssistanceType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class DocumentRequirement extends Model
{
    use HasFactory;

    protected $fillable = [
        'type',
        'doc_type',
        'label',
        'is_required',
        'alternative_group',
        'max_files',
        'is_active',
    ];

    protected $casts = [
        'type' => SafeEnumCast::class . ':' . AssistanceType::class,
        'is_required' => 'boolean',
        'max_files' => 'integer',
        'is_active' => 'boolean',
    ];

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeForType(Builder $query, AssistanceType|string $type): Builder
    {
        return $query->where('type', $type instanceof AssistanceType ? $type->value : $type);
    }
}
