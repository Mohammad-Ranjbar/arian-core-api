<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\EngineNumberLabelPrinter;
use App\Services\RawPrinterService;
use Closure;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class EnterEnginePrintLabelTest extends TestCase
{
    private RawPrinterService $printer;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'cache.default' => 'array',
            'printers.engine_label.ip' => '192.168.147.193',
        ]);
        DB::purge('sqlite');

        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->softDeletes();
        });
        foreach ([
            '2023_10_29_103259_create_permission_tables.php',
            '2023_10_31_101331_create_make_codes_table.php',
            '2023_10_31_102012_create_make_code_user_table.php',
            '2023_11_01_090721_create_salons_table.php',
            '2023_11_01_100949_create_production_lines_table.php',
            '2023_11_01_110055_create_work_group_centers_table.php',
            '2023_01_03_110522_create_locations_table.php',
            '2024_02_18_095359_create_location_user_table.php',
            '2024_03_02_113319_create_send_erps_table.php',
            '2025_07_30_085303_create_vin_engines_table.php',
            '2025_08_02_145324_create_enter_engines_table.php',
            '2025_09_28_125016_alter_enter_engines_table.php',
            '2025_09_29_095518_alter_enter_engines_table.php',
        ] as $migration) {
            (require database_path('migrations/'.$migration))->up();
        }
        DB::table('users')->insert(['id' => 1, 'name' => 'Print operator']);
        DB::table('salons')->insert(['id' => 1, 'title' => 'Salon']);
        DB::table('production_lines')->insert(['id' => 1, 'title' => 'Engine line', 'salon_id' => 1]);
        DB::table('make_codes')->insert(['id' => 1, 'title' => 'Make code', 'reference' => 'MC1']);
        DB::table('enter_engines')->insert([
            'id' => 7,
            'engine_no' => '00123ABC456789',
            'production_line_id' => 1,
            'make_code_id' => 1,
            'user_id' => 1,
        ]);
        $user = User::findOrFail(1);
        $user->givePermissionTo(Permission::create(['name' => 'enter-engines.print', 'guard_name' => 'web']));
        $user->givePermissionTo(Permission::create(['name' => 'enter-engines.store', 'guard_name' => 'web']));
        $this->actingAs($user);

        $this->printer = new class extends RawPrinterService
        {
            public array $sent = [];

            public bool $fail = false;

            public ?Closure $beforeSend = null;

            public function sendData(string $ip, string $data): void
            {
                $this->beforeSend?->__invoke();
                $this->sent[] = ['ip' => $ip, 'data' => $data];

                if ($this->fail) {
                    throw new RuntimeException('Simulated printer failure');
                }
            }
        };
        $this->app->instance(RawPrinterService::class, $this->printer);
    }

    public function test_store_sends_label_after_registering_the_engine(): void
    {
        $this->app['auth']->user()->revokePermissionTo('enter-engines.print');
        $this->printer->beforeSend = function (): void {
            $this->assertDatabaseHas('enter_engines', ['engine_no' => '000123ABC', 'counter' => 1]);
        };

        $this->storeEngine('000123ABC')
            ->assertCreated()
            ->assertJsonPath('data.engine_no', '000123ABC')
            ->assertJsonPath('print.sent', true);

        $this->assertSame([[
            'ip' => '192.168.147.193',
            'data' => app(EngineNumberLabelPrinter::class)->renderTspl('000123ABC'),
        ]], $this->printer->sent);
    }

    public function test_store_returns_the_created_engine_when_the_printer_fails(): void
    {
        $this->printer->fail = true;

        $this->storeEngine('000123ABC')
            ->assertCreated()
            ->assertJsonPath('data.engine_no', '000123ABC')
            ->assertJsonPath('print.sent', false)
            ->assertJsonPath('print.message', 'ارسال لیبل به چاپگر انجام نشد؛ تنظیمات، ارتباط و وضعیت چاپگر را بررسی کنید.');

        $this->assertDatabaseHas('enter_engines', ['engine_no' => '000123ABC']);
        $this->assertCount(1, $this->printer->sent);
    }

    public function test_store_reports_unprintable_engine_numbers_without_losing_the_registration(): void
    {
        $this->storeEngine('موتور۱۲۳')
            ->assertCreated()
            ->assertJsonPath('print.sent', false)
            ->assertJsonPath('print.message', 'شماره موتور باید شامل حروف لاتین، اعداد یا علائم قابل چاپ باشد.');

        $this->assertDatabaseHas('enter_engines', ['engine_no' => 'موتور۱۲۳']);
        $this->assertSame([], $this->printer->sent);
    }

    public function test_store_does_not_send_a_label_for_a_duplicate_engine(): void
    {
        $this->storeEngine('00123ABC456789')->assertUnprocessable()->assertJsonValidationErrors('engine_no');

        $this->assertSame([], $this->printer->sent);
    }

    private function storeEngine(string $engineNumber): TestResponse
    {
        return $this->postJson('/api/enter-engines', [
            'engine_no' => $engineNumber,
            'production_line_id' => 1,
            'make_code_id' => 1,
        ]);
    }

    public function test_sends_one_100_by_20_mm_tspl_label(): void
    {
        $this->postJson('/api/enter-engines/7/print', ['printer_ip' => '127.0.0.1', 'engine_no' => 'OTHER'])
            ->assertOk()
            ->assertJsonPath('data.id', 7)
            ->assertJsonPath('data.engine_no', '00123ABC456789')
            ->assertJsonPath('data.printer_ip', '192.168.147.193')
            ->assertJsonPath('data.label_size_mm', [100, 20]);

        $this->assertCount(1, $this->printer->sent);
        $sent = $this->printer->sent[0];
        $this->assertSame('192.168.147.193', $sent['ip']);
        $this->assertStringStartsWith("SIZE 100 mm,20 mm\r\nGAP 2 mm,0 mm\r\nDIRECTION 1\r\nCLS\r\nBITMAP 0,0,100,160,0,", $sent['data']);
        $this->assertStringEndsWith("\r\nPRINT 1,1\r\n", $sent['data']);
        $this->assertSame(app(EngineNumberLabelPrinter::class)->renderTspl('00123ABC456789'), $sent['data']);
        $this->assertDatabaseHas('enter_engines', ['id' => 7, 'engine_no' => '00123ABC456789']);
    }

    public function test_printer_failure_returns_502(): void
    {
        $this->printer->fail = true;

        $this->postJson('/api/enter-engines/7/print')->assertStatus(502);

        $this->assertCount(1, $this->printer->sent);
    }

    public function test_unknown_id_returns_404_without_printing(): void
    {
        $this->postJson('/api/enter-engines/999/print')->assertNotFound();

        $this->assertSame([], $this->printer->sent);
    }

    public function test_print_permission_is_required(): void
    {
        $this->app['auth']->user()->revokePermissionTo('enter-engines.print');

        $this->postJson('/api/enter-engines/7/print')->assertForbidden();

        $this->assertSame([], $this->printer->sent);
    }

    public function test_authentication_is_required(): void
    {
        $this->app['auth']->forgetGuards();

        $this->postJson('/api/enter-engines/7/print')->assertUnauthorized();

        $this->assertSame([], $this->printer->sent);
    }

    public static function invalidEngineNumbers(): array
    {
        return [
            'empty' => [''],
            'blank' => ['   '],
            'unsupported characters' => ['موتور۱۲۳'],
            'control characters' => ["ABC\n123"],
            'too wide for label' => [str_repeat('A', 70)],
        ];
    }

    #[DataProvider('invalidEngineNumbers')]
    public function test_invalid_engine_numbers_are_rejected_without_printing(string $engineNumber): void
    {
        DB::table('enter_engines')->where('id', 7)->update(['engine_no' => $engineNumber]);

        $this->postJson('/api/enter-engines/7/print')->assertUnprocessable()->assertJsonValidationErrors('engine_no');

        $this->assertSame([], $this->printer->sent);
    }

    public function test_printer_address_can_be_configured_on_the_server(): void
    {
        config(['printers.engine_label.ip' => '192.0.2.10']);

        $this->postJson('/api/enter-engines/7/print')->assertOk()->assertJsonPath('data.printer_ip', '192.0.2.10');

        $this->assertSame('192.0.2.10', $this->printer->sent[0]['ip']);
    }

    public static function invalidPrinterConfigurations(): array
    {
        return [
            'missing config file or stale cache' => [[]],
            'null address' => [['engine_label' => ['ip' => null]]],
            'empty address' => [['engine_label' => ['ip' => '']]],
            'blank address' => [['engine_label' => ['ip' => '   ']]],
            'boolean address' => [['engine_label' => ['ip' => false]]],
            'array address' => [['engine_label' => ['ip' => []]]],
        ];
    }

    #[DataProvider('invalidPrinterConfigurations')]
    public function test_missing_or_invalid_printer_configuration_returns_502_without_printing(array $configuration): void
    {
        config(['printers' => $configuration]);

        $this->postJson('/api/enter-engines/7/print')
            ->assertStatus(502)
            ->assertJsonPath('message', 'ارسال لیبل به چاپگر انجام نشد؛ تنظیمات، ارتباط و وضعیت چاپگر را بررسی کنید.');

        $this->assertSame([], $this->printer->sent);
    }

    public function test_missing_printer_configuration_is_reported_before_rendering_the_label(): void
    {
        config(['printers' => []]);
        $service = $this->getMockBuilder(EngineNumberLabelPrinter::class)
            ->setConstructorArgs([$this->printer])
            ->onlyMethods(['renderTspl'])
            ->getMock();
        $service->expects($this->never())->method('renderTspl');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('آدرس چاپگر لیبل موتور در printers.engine_label.ip تنظیم نشده یا معتبر نیست؛ ENGINE_LABEL_PRINTER_IP و کش تنظیمات را بررسی کنید.');

        $service->print('00123ABC456789');
    }
}
