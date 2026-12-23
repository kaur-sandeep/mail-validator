<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DisposableEmailDomain extends Model
{
    protected $fillable = ['domain', 'dataset_key', 'dataset_updated_at'];

    protected function casts(): array
    {
        return ['dataset_updated_at' => 'datetime'];
    }
}