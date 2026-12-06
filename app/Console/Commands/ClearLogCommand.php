<?php

namespace App\Console\Commands;

use FilesystemIterator;
use Illuminate\Console\Command;
use UnexpectedValueException;

class ClearLogCommand extends Command
{
    protected $signature = 'clear:log';

    protected $description = 'خالی کردن همهٔ فایل‌های .log در پوشهٔ لاگ';

    public function handle(): int
    {
        $directory = storage_path('logs');

        try {
            $files = new FilesystemIterator($directory);
        } catch (UnexpectedValueException) {
            $this->error("پوشهٔ لاگ قابل خواندن نیست: {$directory}");

            return self::FAILURE;
        }

        $count = 0;
        $failed = false;

        foreach ($files as $file) {
            if (strtolower($file->getExtension()) !== 'log' || $file->isLink() || ! $file->isFile()) {
                continue;
            }

            if (@file_put_contents($file->getPathname(), '') === false) {
                $this->error('خالی کردن فایل ناموفق بود: '.$file->getFilename());
                $failed = true;

                continue;
            }

            $count++;
        }

        $this->info("تعداد فایل‌های لاگ خالی‌شده: {$count}");

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
