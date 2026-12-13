<?php

namespace App\Models;

use App\Casts\SafeEnumCast;
use App\Enums\ApplicationStatus;
use App\Enums\AssistanceType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Application extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'ticket_number',
        'beneficiary_id',
        'hamlet_id',
        'reporter_name',
        'reporter_phone',
        'reporter_relationship',
        'assistance_type',
        'status',
        'description',
        'needs_description',
        'assistance_details',
        'is_on_behalf',
        'status_note',
        'latitude',
        'longitude',
        'priority_score',
        'urgency_level',
        'submitted_at',
        'verified_at',
        'approved_at',
        'completed_at',
        'survey_scheduled_at',
    ];

    protected $casts = [
        'status' => SafeEnumCast::class . ':' . ApplicationStatus::class,
        'assistance_type' => SafeEnumCast::class . ':' . AssistanceType::class,
        'is_on_behalf' => 'boolean',
        'submitted_at' => 'datetime',
        'verified_at' => 'datetime',
        'approved_at' => 'datetime',
        'completed_at' => 'datetime',
        'survey_scheduled_at' => 'datetime',
        'priority_score' => 'integer',
        'assistance_details' => 'array',
        'latitude' => 'float',
        'longitude' => 'float',
    ];

    public function beneficiary(): BelongsTo
    {
        return $this->belongsTo(Beneficiary::class);
    }

    public function hamlet(): BelongsTo
    {
        return $this->belongsTo(Hamlet::class);
    }

    public function verifications(): HasMany
    {
        return $this->hasMany(Verification::class);
    }

    public function latestVerification(): HasOne
    {
        return $this->hasOne(Verification::class)->latestOfMany();
    }

    public function assistance(): HasOne
    {
        return $this->hasOne(Assistance::class);
    }

    public function funding(): HasOne
    {
        return $this->hasOne(Funding::class);
    }

    public function procurement(): HasOne
    {
        return $this->hasOne(Procurement::class);
    }

    public function handover(): HasOne
    {
        return $this->hasOne(Handover::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(Document::class);
    }

    public function notifications(): HasMany
    {
        return $this->hasMany(Notification::class);
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class);
    }

    public function forwardings(): HasMany
    {
        return $this->hasMany(ApplicationForwarding::class);
    }
}
