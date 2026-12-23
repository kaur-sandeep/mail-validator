<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class EmailList extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id', 'name', 'original_filename', 'file_path', 'file_type',
        'original_columns', 'email_column_index', 'status', 'total_rows',
        'processed_rows', 'duplicate_rows', 'completed_at', 'upload_expires_at',
    ];

    protected function casts(): array
    {
        return [
            'original_columns' => 'array',
            'email_column_index' => 'integer',
            'total_rows' => 'integer',
            'processed_rows' => 'integer',
            'duplicate_rows' => 'integer',
            'completed_at' => 'datetime',
            'upload_expires_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function verifications(): HasMany
    {
        return $this->hasMany(EmailVerification::class);
    }

    public function jobs(): HasMany
    {
        return $this->hasMany(VerificationJob::class);
    }

    public function insight(): HasOne
    {
        return $this->hasOne(EmailListInsight::class);
    }
}