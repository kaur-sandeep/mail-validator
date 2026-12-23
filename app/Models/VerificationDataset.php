<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VerificationDataset extends Model
{
    protected $fillable = [
        'dataset_key', 'source_url', 'license', 'checksum', 'record_count',
        'updated_at_source', 'imported_at', 'details',
    ];

    protected function casts(): array
    {
        return [
            'record_count' => 'integer',
            'updated_at_source' => 'datetime',
            'imported_at' => 'datetime',
            'details' => 'array',
        ];
    }
}