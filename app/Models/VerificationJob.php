<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VerificationJob extends Model
{
    protected $fillable = [
        'email_list_id', 'batch_uuid', 'first_row_number', 'last_row_number',
        'status', 'attempts', 'failure_reason', 'started_at', 'finished_at',
    ];

    protected function casts(): array
    {
        return [
            'first_row_number' => 'integer',
            'last_row_number' => 'integer',
            'attempts' => 'integer',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function emailList(): BelongsTo
    {
        return $this->belongsTo(EmailList::class);
    }
}