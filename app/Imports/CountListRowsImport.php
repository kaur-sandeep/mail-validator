<?php

namespace App\Imports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Concerns\WithStartRow;

class CountListRowsImport implements ToCollection, WithChunkReading, WithStartRow
{
    public int $count = 0;

    public function collection(Collection $rows): void
    {
        $this->count += $rows->count();
    }

    public function chunkSize(): int
    {
        return config('verification.chunk_size');
    }

    public function startRow(): int
    {
        return 2;
    }
}