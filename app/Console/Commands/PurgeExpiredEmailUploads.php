<?php

namespace App\Console\Commands;

use App\Models\EmailList;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class PurgeExpiredEmailUploads extends Command
{
    protected $signature = 'mailgauge:purge-uploads';

    protected $description = 'Delete expired private source uploads while retaining verification rows';

    public function handle(): int
    {
        EmailList::query()
            ->whereNotNull('upload_expires_at')
            ->where('upload_expires_at', '<=', now())
            ->whereNotIn('status', ['queued', 'processing'])
            ->orderBy('id')
            ->chunkById(100, function ($lists): void {
                foreach ($lists as $list) {
                    Storage::disk('local')->delete($list->file_path);
                    $list->update(['file_path' => '', 'upload_expires_at' => null]);
                }
            });

        $this->info('Expired uploads purged.');

        return self::SUCCESS;
    }
}