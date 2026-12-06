<?php

namespace App\Jobs;

use App\Services\PdfPrinter;
use App\Services\PrintJobLogger;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Mpdf\Mpdf;
use Picqer\Barcode\BarcodeGeneratorSVG;
use Throwable;

class PrintEngineLableJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 90;

    public int $tries = 1;

    public bool $failOnTimeout = true;

    public function __construct(
        protected readonly string $engineNumber,
        protected readonly string $printerAddress
    ) {
        $this->onQueue('printing');
    }

    public function handle(PdfPrinter $printer): void
    {
        $printer->send($this->printerAddress, [
            'mode' => 'utf-8',
            'format' => [100, 20],
            'margin_left' => 0,
            'margin_right' => 0,
            'margin_top' => 0,
            'margin_bottom' => 0,
        ], function (Mpdf $mpdf): void {
            $generator = new BarcodeGeneratorSVG;
            $mpdf->imageVars['engineBarcode'] = $generator->getBarcode(
                $this->engineNumber,
                $generator::TYPE_CODE_128,
            );
            $mpdf->AddPage();
            $mpdf->Image('var:engineBarcode', 18, 3, 64, 9);

            $mpdf->SetFont('dejavusans', '', 12);
            $textWidth = $mpdf->GetStringWidth($this->engineNumber);
            if ($textWidth > 90) {
                $mpdf->SetFontSize(12 * 90 / $textWidth);
            }

            $mpdf->SetXY(0, 13);
            $mpdf->Cell(100, 5, $this->engineNumber, 0, 0, 'C');
        });
    }

    public function failed(Throwable $exception): void
    {
        app(PrintJobLogger::class)->error('چاپ لیبل شماره موتور ناموفق بود.', $exception, [
            'job' => self::class,
            'queue' => $this->queue,
            'printer_ip' => $this->printerAddress,
        ]);
    }
}
