<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VerificationLog extends Model
{
    protected $fillable = [
        'email_verification_id', 'user_id', 'stage', 'outcome', 'details',
    ];

    protected function casts(): array
    {
        return ['details' => 'array'];
    }

    public function verification(): BelongsTo
    {
        return $this->belongsTo(EmailVerification::class, 'email_verification_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}