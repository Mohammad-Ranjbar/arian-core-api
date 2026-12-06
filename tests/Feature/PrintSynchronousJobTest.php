<?php

namespace Tests\Feature;

use App\Jobs\PrintEngineLableJob;
use App\Jobs\PrintSynchronousJob;
use App\Services\RawPrinterService;
use App\Services\TrackingService\ProductionLineTrackingService;
use ErrorException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class PrintSynchronousJobTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'queue.connections.database.connection' => 'sqlite',
        ]);
        DB::purge('sqlite');

        $this->directory = sys_get_temp_dir().'/synchronous-test-'.Str::uuid();
        File::makeDirectory($this->directory, 0700);
        $blockedStorage = $this->directory.'/storage';
        File::put($blockedStorage, '');
        $this->app->useStoragePath($blockedStorage);
        config([
            'view.compiled' => storage_path('framework/views'),
            'logging.channels.single.path' => $this->directory.'/laravel.log',
        ]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->directory);

        parent::tearDown();
    }

    public static function synchronousTypes(): array
    {
        return [['engine'], ['other']];
    }

    #[DataProvider('synchronousTypes')]
    public function test_it_sends_a_pdf_when_storage_cannot_be_used(string $type): void
    {
        $this->createCompletedSynchronous($type);
        $this->expectPdf('192.0.2.10');

        Queue::connection('sync')->push(new PrintSynchronousJob(1), '', 'printing');
    }

    public function test_engine_number_label_uses_the_same_storage_independent_print_path(): void
    {
        $this->expectPdf('192.0.2.11');

        Queue::connection('sync')->push(new PrintEngineLableJob('MOT00123', '192.0.2.11'), '', 'printing');
    }

    public function test_printer_failure_is_written_to_the_laravel_log_with_the_original_error(): void
    {
        $this->createCompletedSynchronous('engine');
        $printer = $this->createMock(RawPrinterService::class);
        $printer->expects($this->once())->method('sendData')->willThrowException(new RuntimeException('Printer disconnected'));
        $this->app->instance(RawPrinterService::class, $printer);

        try {
            Queue::connection('sync')->push(new PrintSynchronousJob(1), '', 'printing');
            $this->fail('The failed sends must fail the job.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Printer disconnected', $exception->getMessage());
        }

        $log = File::get($this->directory.'/laravel.log');
        $this->assertStringContainsString('چاپ سنکرون ناموفق بود.', $log);
        $this->assertStringContainsString('"synchronous_id":1', $log);
        $this->assertStringContainsString('Printer disconnected', $log);
    }

    public function test_mpdf_directory_creation_permission_error_is_logged_with_its_workspace(): void
    {
        $readOnlyDirectory = $this->directory.'/read-only';
        File::makeDirectory($readOnlyDirectory, 0500);
        if (is_writable($readOnlyDirectory)) {
            $this->markTestSkipped('This PHP user can write to a read-only directory.');
        }

        config(['printers.pdf_temp_dir' => $this->directory]);
        $this->createCompletedSynchronous('engine');
        $printer = $this->createMock(RawPrinterService::class);
        $printer->expects($this->never())->method('sendData');
        $this->app->instance(RawPrinterService::class, $printer);

        $workspace = null;
        $files = $this->createPartialMock(Filesystem::class, ['makeDirectory']);
        $files->expects($this->once())->method('makeDirectory')
            ->willReturnCallback(function (string $path) use ($readOnlyDirectory, &$workspace): bool {
                $workspace = $path;

                return rename($readOnlyDirectory, $path);
            });
        $this->app->instance(Filesystem::class, $files);

        try {
            Queue::connection('sync')->push(new PrintSynchronousJob(1), '', 'printing');
            $this->fail('mPDF must fail when it cannot create its cache directory.');
        } catch (RuntimeException $exception) {
            $original = $exception->getPrevious();
            $this->assertInstanceOf(ErrorException::class, $original);
            $this->assertStringEndsWith('/mpdf/src/Cache.php', $original->getFile());
            $this->assertStringContainsString('mkdir(): Permission denied', $original->getMessage());
        }

        $this->assertStringStartsWith($this->directory.'/arian-print-', $workspace);
        $log = File::get($this->directory.'/laravel.log');
        $this->assertStringContainsString($workspace, $log);
        $this->assertStringContainsString('mkdir(): Permission denied', $log);
        $this->assertStringContainsString('"synchronous_id":1', $log);
        $this->assertDirectoryDoesNotExist($workspace);
    }

    public function test_unavailable_laravel_log_falls_back_to_the_php_error_log(): void
    {
        config(['logging.channels.single.path' => storage_path('logs/laravel.log')]);
        $phpLog = $this->directory.'/php-errors.log';
        $previousLog = ini_set('error_log', $phpLog);

        try {
            (new PrintSynchronousJob(123))->failed(new RuntimeException('Temporary directory is not writable'));
        } finally {
            ini_set('error_log', $previousLog);
        }

        $log = File::get($phpLog);
        $this->assertStringContainsString('"synchronous_id":123', $log);
        $this->assertStringContainsString('Temporary directory is not writable', $log);
        $this->assertStringContainsString('laravel_log_error', $log);
    }

    public function test_a_full_synchronous_group_is_queued_only_after_commit(): void
    {
        $this->createSynchronousTables('engine');
        (require database_path('migrations/2024_05_08_134548_create_jobs_table.php'))->up();
        config(['queue.default' => 'database']);
        $service = new ProductionLineTrackingService;
        $vin = 'VIN001234567890AB';

        DB::transaction(function () use ($service, $vin): void {
            $service->submitSynchronous($vin, 1);
            $this->assertDatabaseHas('synchronous', ['capacity' => 1]);
            $this->assertDatabaseCount('jobs', 0);
        });
        $this->assertDatabaseCount('jobs', 0);

        DB::beginTransaction();
        $service->submitSynchronous($vin, 1);
        $this->assertDatabaseCount('jobs', 0);
        DB::rollBack();
        $this->assertDatabaseHas('synchronous', ['capacity' => 1]);
        $this->assertDatabaseCount('jobs', 0);

        DB::transaction(function () use ($service, $vin): void {
            $service->submitSynchronous($vin, 1);
            $this->assertDatabaseHas('synchronous', ['capacity' => 0]);
            $this->assertDatabaseCount('jobs', 0);
        });
        $this->assertDatabaseCount('jobs', 1);
        $this->assertDatabaseHas('jobs', ['queue' => 'printing']);
    }

    private function expectPdf(string $ip): void
    {
        $printer = $this->createMock(RawPrinterService::class);
        $printer->expects($this->once())->method('sendData')->with($ip, $this->callback(
            fn (string $contents): bool => str_starts_with($contents, '%PDF-') && str_ends_with(trim($contents), '%%EOF'),
        ));
        $this->app->instance(RawPrinterService::class, $printer);
    }

    private function createCompletedSynchronous(string $type): void
    {
        $this->createSynchronousTables($type);
        DB::table('synchronous')->insert(['id' => 1, 'synchronous_type_id' => 1, 'counter' => 1, 'capacity' => 0]);
        DB::table('synchronous_items')->insert([
            'synchronous_id' => 1, 'vin' => 'VIN001234567890AB', 'erp_product_item_id' => 1, 'created_at' => now(),
        ]);
    }

    private function createSynchronousTables(string $type): void
    {
        Schema::create('production_lines', function (Blueprint $table): void {
            $table->id();
            $table->string('prefix');
            $table->softDeletes();
        });
        foreach (['car_models', 'make_codes', 'erp_product_items'] as $name) {
            Schema::create($name, function (Blueprint $table): void {
                $table->id();
                $table->string('title');
                $table->string('reference')->nullable();
            });
        }
        Schema::create('car_model_locations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('car_model_id');
        });
        Schema::create('vehicles', function (Blueprint $table): void {
            $table->string('vin')->primary();
            $table->foreignId('car_model_id');
            $table->foreignId('make_code_id');
            $table->softDeletes();
        });
        foreach ([
            '2024_08_18_100439_create_synchronous_types_table.php',
            '2024_08_18_100452_create_synchronouses_table.php',
            '2024_08_18_100502_create_synchronous_items_table.php',
            '2024_09_22_103711_alter_synchronous_types_table.php',
            '2025_02_24_145837_create_synchronous_items_table.php',
            '2025_02_24_164835_alter_synchronous_items_table.php',
            '2025_05_11_155525_alter_type_to__synchronous_type_model.php',
        ] as $migration) {
            (require database_path('migrations/'.$migration))->up();
        }
        DB::table('production_lines')->insert(['id' => 1, 'prefix' => 'L']);
        DB::table('car_models')->insert(['id' => 1, 'title' => 'مدل نمونه']);
        DB::table('make_codes')->insert(['id' => 1, 'title' => 'رنگ نمونه']);
        DB::table('erp_product_items')->insert(['id' => 1, 'title' => 'قطعه نمونه', 'reference' => 'ERP-1']);
        DB::table('vehicles')->insert(['vin' => 'VIN001234567890AB', 'car_model_id' => 1, 'make_code_id' => 1]);
        DB::table('synchronous_types')->insert([
            'id' => 1, 'production_line_id' => 1, 'title' => 'سنکرون نمونه', 'printer_ip' => '192.0.2.10', 'qty' => 2, 'type' => $type,
        ]);
        DB::table('synchronous_type_items')->insert(['synchronous_type_id' => 1, 'car_model_id' => 1, 'erp_product_item_id' => 1]);
    }
}
