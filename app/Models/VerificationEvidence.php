<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VerificationEvidence extends Model
{
    protected $fillable = [
        'email_verification_id', 'layer', 'run_uuid', 'source', 'status', 'response_code',
        'response_message', 'verified_at', 'error_details', 'is_conclusive', 'metadata',
    ];

    protected function casts(): array
    {
        return [
            'response_code' => 'integer',
            'verified_at' => 'datetime',
            'error_details' => 'array',
            'is_conclusive' => 'boolean',
            'metadata' => 'array',
        ];
    }

    public function verification(): BelongsTo
    {
        return $this->belongsTo(EmailVerification::class, 'email_verification_id');
    }
}