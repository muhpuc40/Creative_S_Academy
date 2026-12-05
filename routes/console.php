<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Muhpuc40\Chunkit\Models\ChunkedUpload;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');


Schedule::command('orders:expire')->everySixHours()->withoutOverlapping();
Schedule::command('security:check')->daily()->withoutOverlapping();
Schedule::command('chunkit:prune')->dailyAt('03:00');
Schedule::command('notifications:access-ending')->dailyAt('10:00')->withoutOverlapping();
Schedule::command('notifications:prune')->dailyAt('03:30');
Schedule::call(function () {
    $disk = Storage::disk(config('chunkit.final_disk'));

    ChunkedUpload::where('status', ChunkedUpload::STATUS_COMPLETED)
        ->where('updated_at', '<', now()->subDay())
        ->get()
        ->each(function ($upload) use ($disk) {
            /** @var ChunkedUpload $upload */
            if ($upload->destination_path) {
                $disk->deleteDirectory(dirname($upload->destination_path));
            }
            $upload->delete();
        });


    $root = Str::before(config('chunkit.final_path_pattern'), '/{uuid}');
    $dayAgo = now()->subDay()->getTimestamp();

    foreach ($disk->directories($root) as $folder) {
        if (ChunkedUpload::where('upload_id', basename($folder))->exists()) {
            continue;
        }
        $lastChange = collect($disk->allFiles($folder))->map(fn($file) => $disk->lastModified($file))->max() ?? 0;
        if ($lastChange < $dayAgo) {
            $disk->deleteDirectory($folder);
        }
    }
})->hourly()->name('chunkit:forget-unsaved-uploads');
