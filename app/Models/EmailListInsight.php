<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmailListInsight extends Model
{
    protected $fillable = [
        'email_list_id', 'total_emails', 'clean_percentage', 'invalid_percentage',
        'risk_percentage', 'disposable_percentage', 'role_percentage',
        'unknown_percentage', 'catch_all_percentage', 'estimated_bounce_exposure',
        'estimated_list_risk', 'campaign_readiness',
        'recommended_actions', 'computed_at',
    ];

    protected function casts(): array
    {
        return [
            'total_emails' => 'integer',
            'recommended_actions' => 'array',
            'computed_at' => 'datetime',
        ];
    }

    public function emailList(): BelongsTo
    {
        return $this->belongsTo(EmailList::class);
    }
}