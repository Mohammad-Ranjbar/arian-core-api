<?php

namespace App\Exports;

use App\Events\JobProcessEvent;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\DefaultValueBinder;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Conditional;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class FaultReportExport extends DefaultValueBinder implements FromCollection, ShouldAutoSize, WithColumnWidths, WithCustomValueBinder, WithEvents, WithHeadings, WithMapping
{
    public function __construct(
        private readonly Collection $data,
        private array $eventData,
        private readonly bool $qc = false,
    ) {}

    public function columnWidths(): array
    {
        return $this->qc ? [
            'A' => 23, 'B' => 17, 'C' => 9, 'D' => 9,
            'E' => 12, 'F' => 23, 'G' => 12, 'H' => 24,
            'I' => 21, 'J' => 21, 'K' => 38, 'L' => 20,
            'M' => 19, 'N' => 12, 'O' => 14, 'P' => 14,
        ] : [];
    }

    public function bindValue(Cell $cell, $value): bool
    {
        if ($this->qc && is_string($value)) {
            $cell->setValueExplicit($value, DataType::TYPE_STRING);

            return true;
        }

        return parent::bindValue($cell, $value);
    }

    /**
     * @return mixed
     */
    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event): void {
                $sheet = $event->sheet->getDelegate();
                $sheet->setRightToLeft(true);

                if ($this->qc) {
                    $this->styleQcSheet($sheet);
                }
            },
        ];
    }

    private function styleQcSheet(Worksheet $sheet): void
    {
        $lastRow = $sheet->getHighestDataRow();
        $range = 'A1:P'.$lastRow;

        $sheet->setTitle('ایرادهای کنترل کیفیت')
            ->setShowGridlines(false)
            ->freezePane('B2')
            ->setAutoFilter($range);
        $sheet->getTabColor()->setRGB('336B87');
        $sheet->getStyle($range)->applyFromArray([
            'font' => ['name' => 'Arial', 'size' => 10, 'color' => ['rgb' => '233B50']],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getStyle('A1:P1')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '233B50']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'wrapText' => true],
            'borders' => ['vertical' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'FFFFFF']]],
        ]);
        $sheet->getStyle('P1')->getFill()->getStartColor()->setRGB('336B87');
        $sheet->getRowDimension(1)->setRowHeight(26);

        if ($lastRow > 1) {
            $bodyRange = 'A2:P'.$lastRow;
            $sheet->getStyle($bodyRange)->getAlignment()
                ->setHorizontal(Alignment::HORIZONTAL_RIGHT)->setWrapText(true);

            foreach (['A2:A', 'C2:E', 'G2:G', 'I2:J', 'P2:P'] as $columns) {
                $sheet->getStyle($columns.$lastRow)->getAlignment()
                    ->setHorizontal(Alignment::HORIZONTAL_CENTER)
                    ->setReadOrder(Alignment::READORDER_LTR);
            }
            foreach (['A2:A', 'E2:E', 'G2:G'] as $columns) {
                $sheet->getStyle($columns.$lastRow)->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
            }

            $band = new Conditional;
            $band->setConditionType(Conditional::CONDITION_EXPRESSION)->addCondition('MOD(ROW(),2)=0');
            $band->getStyle()->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('EEF4F8');
            $sheet->getStyle($bodyRange)->setConditionalStyles([$band]);
        }

        $sheet->getPageSetup()->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)
            ->setPaperSize(PageSetup::PAPERSIZE_A3)
            ->setFitToWidth(1)
            ->setFitToHeight(0)
            ->setRowsToRepeatAtTopByStartAndEnd(1, 1)
            ->setPrintArea($range);
        $sheet->setSelectedCell('A1');
    }

    /**
     * @return string[]
     */
    public function headings(): array
    {
        $headings = [
            'VIN',
            'کاربر',
            'متد',
            'شدت',
            'کد آسیب',
            'عنوان آسیب',
            'کد قطعه',
            'عنوان قطعه',
            'زمان بررسی',
            'زمان',
            'توضیحات',
            'لوکیشن',
            'دسته بندی ایراد',
            'تولید',
            'نوع تولید',
        ];

        if ($this->qc) {
            $headings[] = 'نوع محل';
        }

        return $headings;
    }

    public function collection(): Collection
    {
        return $this->data;
    }

    public function map($row): array
    {
        $values = [
            $row->vin,
            $row->user?->name ?? '',
            $row->method,
            $row->intensity,
            $row->incident?->code ?? '',
            $row->incident?->title ?? '',
            $row->element?->code ?? '',
            $row->element?->title ?? '',
            $row->checked_at ? jdate($row->checked_at)->toString() : null,
            $row->created_at ? jdate($row->created_at)->toString() : null,
            $row->description,
            $row->customLocation?->title,
            $row->incidentCategory?->title ?? '',
            $row->vin_type,
            $row->production_type,
        ];

        if ($this->qc) {
            $values[] = $row->location_type;
        }

        $this->eventData['done']++;
        $this->eventData['success']++;
        $this->sendEvent();

        return $values;
    }

    public function sendEvent(): void
    {
        event(new JobProcessEvent($this->eventData));
    }
}
