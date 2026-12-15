<?php

namespace App\Models;

use App\Casts\SafeEnumCast;
use App\Enums\DinasStatus;
use App\Enums\SentVia;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ApplicationForwarding extends Model
{
    use HasFactory;

    protected $fillable = [
        'application_id',
        'forward_target_id',
        'forwarded_to_name',
        'letter_number',
        'sent_via',
        'email_status',
        'email_error',
        'sent_to_email',
        'email_attempts',
        'sent_at',
        'sent_by',
        'package_pdf_path',
        'dinas_status',
        'dinas_status_note',
    ];

    protected $casts = [
        'sent_via' => SafeEnumCast::class . ':' . SentVia::class,
        'sent_at' => 'datetime',
        'dinas_status' => SafeEnumCast::class . ':' . DinasStatus::class,
        'email_attempts' => 'integer',
    ];

    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }

    public function forwardTarget(): BelongsTo
    {
        return $this->belongsTo(ForwardTarget::class);
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }
}
