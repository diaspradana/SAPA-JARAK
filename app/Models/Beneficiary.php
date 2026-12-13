<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Beneficiary extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'nik',
        'kk_number',
        'phone',
        'hamlet_id',
        'rt',
        'rw',
        'address',
        'is_unregistered',
        'dtks_status',
    ];

    protected $casts = [
        'is_unregistered' => 'boolean',
    ];

    public function hamlet(): BelongsTo
    {
        return $this->belongsTo(Hamlet::class);
    }

    public function applications(): HasMany
    {
        return $this->hasMany(Application::class);
    }

}
