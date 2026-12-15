<?php

namespace App\Models;

use App\Casts\SafeEnumCast;
use App\Enums\AssistanceType;
use App\Enums\CriterionInputType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SurveyCriterion extends Model
{
    use HasFactory;

    protected $fillable = [
        'type',
        'label',
        'input_type',
        'options',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'type' => SafeEnumCast::class . ':' . AssistanceType::class,
        'input_type' => SafeEnumCast::class . ':' . CriterionInputType::class,
        'options' => 'array',
        'sort_order' => 'integer',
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
