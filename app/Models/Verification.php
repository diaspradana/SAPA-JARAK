<?php

namespace App\Models;

use App\Casts\SafeEnumCast;
use App\Enums\Recommendation;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Verification extends Model
{
    use HasFactory;

    protected $fillable = [
        'application_id',
        'verifier_id',
        'verification_level',
        'latitude',
        'longitude',
        'answers',
        'recommendation',
        'notes',
        'verified_at',
        'surveyed_at',
    ];

    protected $hidden = [
        'parameters_checklist',
        'calculated_score',
        'signature_svg',
    ];

    protected $casts = [
        'recommendation' => SafeEnumCast::class . ':' . Recommendation::class,
        'answers' => 'array',
        'latitude' => 'float',
        'longitude' => 'float',
        'verified_at' => 'datetime',
        'surveyed_at' => 'datetime',
    ];

    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verifier_id');
    }
}
