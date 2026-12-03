<?php

namespace App\Console\Commands;

use App\Models\Legacy\ExpenseReceipt;
use App\Models\Legacy\FileInfo;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

#[Signature('legacy:migrate-files-to-storage {--delete}')]
#[Description('Migrates Files form DB to Storage')]
class LegacyMigrateFilesToStorage extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): void
    {
        FileInfo::lazy(20)->each(function (FileInfo $fileInfo): void {
            $data = $fileInfo->fileData;
            $link = $fileInfo->link;
            $beleg = ExpenseReceipt::find($link);
            $expenses_id = $beleg?->auslagen_id;
            $pdfData = $data?->data;
            $hash = $fileInfo->hashname;
            $path = "auslagen/$expenses_id/$hash.pdf";
            if ($pdfData !== null) {
                if (empty($data->diskpath)) {
                    $data->diskpath = $path;
                }
                if (! Storage::has($path)) {
                    Storage::put($path, $pdfData);
                }
                if ($this->option('delete') === true) {
                    $data->data = null;
                }
                $data->save();
                $this->info($path);
            }
        });
    }
}
