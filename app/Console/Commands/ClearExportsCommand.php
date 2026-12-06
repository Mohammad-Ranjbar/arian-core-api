<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ClearExportsCommand extends Command
{
    protected $signature = 'clear:exports {--dry-run : نمایش فایل‌ها بدون حذف}';

    protected $description = 'حذف فایل‌های خروجی گزارش‌ها از فضای ذخیره‌سازی محلی';

    public function handle(): int
    {
        $storageRoot = realpath(storage_path());

        if ($storageRoot === false) {
            $this->error('مسیر فضای ذخیره‌سازی در دسترس نیست.');

            return self::FAILURE;
        }

        $dryRun = $this->option('dry-run');
        $count = 0;
        $failed = false;

        foreach ([
            'app/public/exports' => ['xlsx', 'csv'],
            // Excel::store writes a second barcode CSV relative to the local disk root.
            'app/app/public/exports' => ['csv'],
        ] as $directory => $extensions) {
            $path = $storageRoot.'/'.$directory;

            if (! File::isDirectory($path)) {
                continue;
            }

            if (realpath($path) !== $path) {
                $this->error("مسیر خروجی از طریق پیوند نمادین قابل دسترسی است و بررسی نشد: {$directory}");
                $failed = true;

                continue;
            }

            foreach (File::files($path) as $file) {
                if ($file->isLink() || ! in_array(strtolower($file->getExtension()), $extensions, true)) {
                    continue;
                }

                $relativePath = $directory.'/'.$file->getFilename();

                if ($dryRun) {
                    $this->line($relativePath);
                } elseif (! File::delete($file->getPathname())) {
                    $this->error("حذف فایل ناموفق بود: {$relativePath}");
                    $failed = true;

                    continue;
                }

                $count++;
            }
        }

        $this->info($dryRun ? "تعداد فایل‌های قابل حذف: {$count}" : "تعداد فایل‌های حذف‌شده: {$count}");

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
