<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ApiUsageLog extends Model
{
    protected $fillable = [
        'api_key_id', 'user_id', 'idempotency_key', 'endpoint', 'http_method',
        'status_code', 'request_count', 'response_id', 'details',
    ];

    protected function casts(): array
    {
        return [
            'status_code' => 'integer',
            'request_count' => 'integer',
            'response_id' => 'integer',
            'details' => 'array',
        ];
    }

    public function apiKey(): BelongsTo
    {
        return $this->belongsTo(ApiKey::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}