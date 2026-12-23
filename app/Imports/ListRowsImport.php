<?php

namespace App\Imports;

use App\Models\EmailList;
use App\Services\EmailListRowProcessor;
use Maatwebsite\Excel\Concerns\OnEachRow;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Concerns\WithStartRow;
use Maatwebsite\Excel\Row;

class ListRowsImport implements OnEachRow, WithChunkReading, WithStartRow
{
    public function __construct(
        private readonly EmailList $emailList,
        private readonly EmailListRowProcessor $processor,
    ) {}

    public function onRow(Row $row): void
    {
        $this->processor->process($this->emailList, $row->getIndex(), $row->toArray());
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