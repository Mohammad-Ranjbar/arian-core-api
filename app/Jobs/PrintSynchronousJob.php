<?php

namespace App\Jobs;

use App\Models\Synchronous;
use App\Services\PdfPrinter;
use App\Services\PrintJobLogger;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Mpdf\Mpdf;
use Picqer\Barcode\BarcodeGeneratorPNG;
use Picqer\Barcode\Exceptions\UnknownTypeException;
use Throwable;

class PrintSynchronousJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 90;

    public int $tries = 1;

    public bool $failOnTimeout = true;

    /**
     * Create a new job instance.
     */
    public function __construct(private readonly int $id)
    {
        $this->onQueue('printing');
    }

    /**
     * @throws UnknownTypeException
     */
    public function handle(PdfPrinter $printer): void
    {
        /** @var Synchronous $synchronous */
        $synchronous = Synchronous::query()->findOrFail($this->id);
        $ip = $synchronous->getAttribute('synchronousType')->printer_ip;
        $type = $synchronous->getAttribute('synchronousType')->type;

        if (! filter_var($ip, FILTER_VALIDATE_IP)) {
            return;
        }
        if ((int) $synchronous->getAttribute('capacity') !== 0) {
            return;
        }

        if ($type === 'engine') {
            $this->enginePrint($printer, $synchronous, $ip);
        }
        if ($type === 'other') {
            $this->otherPrint($printer, $synchronous, $ip);
        }

    }

    public function failed(Throwable $exception): void
    {
        app(PrintJobLogger::class)->error('چاپ سنکرون ناموفق بود.', $exception, [
            'job' => self::class,
            'queue' => $this->queue,
            'synchronous_id' => $this->id,
        ]);
    }

    /**
     * @throws UnknownTypeException
     */
    private function enginePrint(PdfPrinter $printer, Synchronous $synchronous, string $ip): void
    {
        $generator = new BarcodeGeneratorPNG;
        $item = $synchronous->SynchronousItems()->first();
        $barcode = $generator->getBarcode($item->vehicle->vin, $generator::TYPE_CODE_128, 1.6, 20);
        $barcodeImage = base64_encode($barcode);
        $barcodeSrc = 'data:image/png;base64,'.$barcodeImage;
        $content = view('pdf.synchronous-engine', [
            'barcode' => $barcodeSrc,
            'vin' => $item->vehicle->vin,
            'carModel' => $item->vehicle->carModel->title,
            'productItem' => $item->erpProductItem ? $item->erpProductItem->title.' '.$item->erpProductItem->reference : '---',
            'date' => jdate()->format('Y/m/d'),
            'time' => Carbon::now()->format('H:i'),
            'number' => $synchronous->getAttribute('number'),
        ])->render();
        $printer->send($ip, [
            'mode' => 'utf-8',
            'format' => [100, 50],
            'default_font' => 'xbriyaz',
            'margin_left' => 0,
            'margin_right' => 0,
            'margin_top' => 5,
            'margin_bottom' => 0,
            'margin_header' => 0,
            'margin_footer' => 0,
        ], fn (Mpdf $mpdf) => $mpdf->WriteHTML($content));
    }

    /**
     * @throws UnknownTypeException
     */
    private function otherPrint(PdfPrinter $printer, Synchronous $synchronous, string $ip): void
    {
        $generator = new BarcodeGeneratorPNG;
        $barcode = $generator->getBarcode($synchronous->getAttribute('id'), $generator::TYPE_CODE_128);
        $barcodeImage = base64_encode($barcode);
        $barcodeSrc = 'data:image/png;base64,'.$barcodeImage;
        $content = view('pdf.synchronous-other', [
            'barcode' => $barcodeSrc,
            'number' => $synchronous->getAttribute('number'),
            'title' => $synchronous->getAttribute('synchronousType')->title,
            'items' => $synchronous->SynchronousItems()->get()->map(function ($item) {
                return [
                    $item->vehicle->vin,
                    $item->vehicle->getProductionType(),
                    $item->vehicle->carModel->title,
                    $item->erpProductItem?->title,
                    $item->vehicle->makeCode->title,
                    $item->vehicle->data['VariantCode'] ?? '',
                    $item->vehicle->grade ?? '-',
                    jdate($item->created_at)->toDateString(),
                    jdate($item->created_at)->toTimeString(),
                ];
            })->all(),
        ])->render();
        $printer->send($ip, [
            'mode' => 'utf-8',
            'format' => 'A4',
            'default_font' => 'xbriyaz',
            'orientation' => 'L',
        ], function (Mpdf $mpdf) use ($content): void {
            $mpdf->SetDirectionality('rtl');
            $mpdf->WriteHTML($content);
        });
    }
}
