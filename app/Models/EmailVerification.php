<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EmailVerification extends Model
{
    use HasFactory;

    public const STATUS_CLEAN = 'Clean';
    public const STATUS_DIRTY = 'Dirty';
    public const STATUS_RISKY = 'Risky';
    public const STATUS_UNKNOWN = 'Unknown';

    protected $fillable = [
        'user_id', 'email_list_id', 'source_row_number', 'email', 'syntax_status',
        'domain_status', 'mx_status', 'smtp_status', 'spam_trap_status', 'suppression_status',
        'disposable_status', 'role_status', 'catch_all_status', 'mailbox_confidence', 'status',
        'remarks', 'source_data',
    ];

    protected function casts(): array
    {
        return [
            'source_row_number' => 'integer',
            'source_data' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function emailList(): BelongsTo
    {
        return $this->belongsTo(EmailList::class);
    }

    public function logs(): HasMany
    {
        return $this->hasMany(VerificationLog::class);
    }

    public function evidence(): HasMany
    {
        return $this->hasMany(VerificationEvidence::class);
    }
}