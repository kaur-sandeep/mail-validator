<?php

namespace App\Exports;

use App\Models\EmailList;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;

class EmailListExport implements FromQuery, WithHeadings, WithMapping
{
    public function __construct(
        private readonly EmailList $emailList,
        private readonly ?string $status = null,
    ) {}

    public function query(): Builder
    {
        $query = $this->emailList->verifications()->getQuery()->orderBy('source_row_number');

        return match ($this->status) {
            'clean' => $query->where('status', 'Clean'),
            'dirty' => $query->where('status', 'Dirty'),
            'risky' => $query->where('status', 'Risky'),
            'unknown' => $query->where('status', 'Unknown'),
            default => $query,
        };
    }

    public function headings(): array
    {
        return array_merge($this->emailList->original_columns, [
            'Verified email', 'Syntax', 'Domain', 'MX', 'SMTP', 'Mailbox confidence', 'Spam trap', 'Suppression',
            'Disposable', 'Role-based', 'Catch-all', 'Final status', 'Remarks',
        ]);
    }

    public function map($verification): array
    {
        $original = array_map([$this, 'spreadsheetSafe'], array_values($verification->source_data ?? []));

        return array_merge($original, array_map([$this, 'spreadsheetSafe'], [
            $verification->email,
            $verification->syntax_status,
            $verification->domain_status,
            $verification->mx_status,
            $verification->smtp_status,
            $verification->mailbox_confidence,
            $verification->spam_trap_status,
            $verification->suppression_status,
            $verification->disposable_status,
            $verification->role_status,
            $verification->catch_all_status,
            $verification->status,
            $verification->remarks,
        ]));
    }

    public function spreadsheetSafe(mixed $value): mixed
    {
        if (is_string($value) && preg_match('/^[\s\x00-\x1F]*[=+\-@]/u', $value)) {
            return "'".$value;
        }

        return $value;
    }
}