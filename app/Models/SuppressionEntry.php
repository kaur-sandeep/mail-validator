<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SuppressionEntry extends Model
{
    public const REASON_USER = 'user_suppression';
    public const REASON_COMPLAINT = 'complaint';
    public const REASON_UNSUBSCRIBE = 'unsubscribe';
    public const REASON_SPAM_TRAP = 'spam_trap';

    protected $fillable = [
        'user_id', 'normalized_email', 'email_hash', 'reason', 'source',
        'license', 'dataset_key', 'entry_key', 'suppressed_at',
    ];

    protected $hidden = ['email_hash', 'entry_key'];

    protected function casts(): array
    {
        return ['suppressed_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}