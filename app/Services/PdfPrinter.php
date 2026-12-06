<?php

namespace App\Services;

use Closure;
use Illuminate\Filesystem\Filesystem;
use Mpdf\Mpdf;
use RuntimeException;
use Throwable;

class PdfPrinter
{
    public function __construct(
        private readonly Filesystem $files,
        private readonly RawPrinterService $printer,
        private readonly PrintJobLogger $logger,
    ) {}

    public function send(string $ip, array $configuration, Closure $render): void
    {
        $tempRoot = config('printers.pdf_temp_dir') ?: sys_get_temp_dir();
        $tempPath = rtrim($tempRoot, DIRECTORY_SEPARATOR)
            .DIRECTORY_SEPARATOR.'arian-print-'.bin2hex(random_bytes(16));

        $created = false;
        try {
            $created = $this->files->makeDirectory($tempPath, 0700);
            if (! $created) {
                throw new RuntimeException('ایجاد پوشه موقت چاپ امکان‌پذیر نیست.');
            }

            $mpdf = new Mpdf(['tempDir' => $tempPath] + $configuration);
            $render($mpdf);
            $pdf = $mpdf->OutputBinaryData();
        } catch (Throwable $exception) {
            throw new RuntimeException(
                "تولید PDF چاپ در مسیر موقت {$tempPath} ناموفق بود. ".$exception->getMessage(),
                previous: $exception,
            );
        } finally {
            if ($created) {
                try {
                    $this->files->deleteDirectory($tempPath);
                    clearstatcache(true, $tempPath);
                    if (is_dir($tempPath)) {
                        throw new RuntimeException('پوشه موقت چاپ حذف نشد.');
                    }
                } catch (Throwable $exception) {
                    $this->logger->error('پاک‌سازی فایل‌های موقت چاپ انجام نشد.', $exception, ['path' => $tempPath]);
                }
            }
        }

        $this->printer->sendData($ip, $pdf);
    }
}
