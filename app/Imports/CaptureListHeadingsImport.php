<?php

namespace App\Imports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\WithLimit;

class CaptureListHeadingsImport implements ToCollection, WithHeadingRow, WithLimit
{
    public array $headings = [];

    public function collection(Collection $rows): void
    {
        if ($rows->isNotEmpty()) {
            $this->headings = array_map('strval', array_keys($rows->first()->toArray()));
        }
    }

    public function limit(): int
    {
        return 1;
    }
}