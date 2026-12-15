<?php

namespace App\Models;

use App\Casts\SafeEnumCast;
use App\Enums\AssistanceType;
use App\Enums\ForwardTargetType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ForwardTarget extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'serves_type',
        'email',
        'phone',
        'address',
        'is_active',
    ];

    protected $casts = [
        'serves_type' => SafeEnumCast::class . ':' . ForwardTargetType::class,
        'is_active' => 'boolean',
    ];

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeForType(Builder $query, AssistanceType|ForwardTargetType|string $type): Builder
    {
        $value = $type instanceof AssistanceType || $type instanceof ForwardTargetType
            ? $type->value
            : $type;

        return $query->whereIn(
            'serves_type',
            $value === ForwardTargetType::BOTH->value
                ? [ForwardTargetType::BOTH->value]
                : [$value, ForwardTargetType::BOTH->value]
        );
    }

    public function applicationForwardings(): HasMany
    {
        return $this->hasMany(ApplicationForwarding::class);
    }
}
