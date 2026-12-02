<?php

namespace Tests\Feature;

use App\Events\JobProcessEvent;
use App\Http\Middleware\CheckActiveUserMiddleware;
use App\Jobs\ExportJob;
use App\Models\Job;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Tests\TestCase;

class QcFaultExcelReportTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'filesystems.default' => 'local',
        ]);
        DB::purge('sqlite');

        Schema::create('custom_jobs', function (Blueprint $table) {
            $table->uuid('uuid')->primary();
            $table->unsignedBigInteger('user_id');
            $table->string('type');
            $table->string('status')->default('pending');
            $table->json('data');
            $table->json('result')->nullable();
            $table->timestamps();
        });
        Schema::create('make_codes', fn (Blueprint $table) => $table->id());
        Schema::create('vehicles', function (Blueprint $table) {
            $table->string('vin')->primary();
            $table->unsignedBigInteger('make_code_id');
            $table->softDeletes();
        });
        Schema::create('vehicle_incidents', function (Blueprint $table) {
            $table->id();
            $table->string('vin');
            $table->string('type');
            $table->text('description');
            $table->timestamp('checked_at')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });
        (require database_path('migrations/2026_11_29_000000_add_location_type_to_vehicle_incidents_table.php'))->up();

        DB::table('make_codes')->insert(['id' => 1]);
        foreach (['00123456789012345', 'QC-OFF', 'QC-LEGACY', 'PDI'] as $vin) {
            DB::table('vehicles')->insert(['vin' => $vin, 'make_code_id' => 1]);
        }

        $this->withoutMiddleware(CheckActiveUserMiddleware::class);
        $user = new class extends User
        {
            public function can($abilities, $arguments = []): bool
            {
                return $abilities === 'vehicles.faults.qc.report_excel';
            }
        };
        $user->id = 42;
        $this->actingAs($user, 'sanctum');

        Event::fake([JobProcessEvent::class]);
        Queue::fake();
        Storage::fake('local');
    }

    public function test_qc_endpoint_queues_report_and_exports_the_stored_location_type(): void
    {
        $description = "=نمونهٔ متنی\nسطر دوم";
        $cases = [
            '00123456789012345' => ['qc', 'dpu_in'],
            'QC-OFF' => ['qc', 'dpu_off'],
            'QC-LEGACY' => ['qc', null],
            'PDI' => ['pdi', 'dpu_in'],
        ];
        foreach ($cases as $vin => [$type, $locationType]) {
            DB::table('vehicle_incidents')->insert([
                'vin' => $vin,
                'type' => $type,
                'location_type' => $locationType,
                'description' => $description,
                'created_at' => '2026-12-01 11:10:00',
            ]);
        }

        $sheet = $this->downloadReport();

        $this->assertSame('نوع محل', $sheet->getCell('P1')->getValue());
        $rows = $sheet->rangeToArray('A2:P4', calculateFormulas: false);
        $this->assertSame([
            '00123456789012345' => 'dpu_in',
            'QC-OFF' => 'dpu_off',
            'QC-LEGACY' => null,
        ], array_column($rows, 15, 0));
        $this->assertSame(4, $sheet->getHighestDataRow());
        $this->assertNull($sheet->getCell('I2')->getValue());
        $this->assertSame('1405-09-10 11:10:00', $sheet->getCell('J2')->getValue());
        $this->assertSame($description, $sheet->getCell('K2')->getValue());
        $this->assertSame(DataType::TYPE_STRING, $sheet->getCell('K2')->getDataType());
        $this->assertTrue($sheet->getStyle('K2')->getAlignment()->getWrapText());
        $this->assertArrayHasKey('A2:P4', $sheet->getConditionalStylesCollection());
        $this->assertTrue($sheet->getRightToLeft());
        $this->assertSame('B2', $sheet->getFreezePane());
        $this->assertSame('A1:P4', $sheet->getAutoFilter()->getRange());
    }

    public function test_empty_qc_report_preserves_the_headers(): void
    {
        $sheet = $this->downloadReport();

        $this->assertSame('نوع محل', $sheet->getCell('P1')->getValue());
        $this->assertSame(1, $sheet->getHighestDataRow());
        $this->assertSame('A1:P1', $sheet->getAutoFilter()->getRange());
    }

    private function downloadReport(): Worksheet
    {
        $response = $this->getJson('/api/faults/qc/report-excel?date_type=create&from=2026-12-01&to=2026-12-03&make_code[]=1')
            ->assertOk();
        $uuid = $response->json('data.uuid');
        Queue::assertPushed(ExportJob::class, fn ($job) => $job->uuid === $uuid && $job->queue === 'exports');

        (new ExportJob($uuid))->handle();
        $job = Job::query()->findOrFail($uuid);
        $this->assertSame('finished', $job->status);

        parse_str(parse_url($job->result['file'], PHP_URL_QUERY), $query);

        return IOFactory::load(Storage::disk('local')->path('public/'.$query['path']))->getActiveSheet();
    }
}
