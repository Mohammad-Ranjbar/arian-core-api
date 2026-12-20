<?php

namespace Tests\Feature;

use App\Models\TwoBin;
use App\Services\Erp\ErpOdataClient;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Tests\Concerns\CreatesRestErpTables;
use Tests\TestCase;

class TwoBinTest extends TestCase
{
    use CreatesRestErpTables;

    private const INPUT = ['production_line_id' => 1, 'item_reference_no' => "BK'1&2"];

    protected function setUp(): void
    {
        parent::setUp();
        $this->createRestErpTables();
        config(['erp.two_bin' => 'https://erp.test/TwoBin']);
        Schema::create('production_lines', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->softDeletes();
        });
        DB::table('production_lines')->insert(['id' => 1, 'title' => 'Line']);
        (require database_path('migrations/2026_12_19_000000_create_two_bins_table.php'))->up();
    }

    private function grant(string ...$actions): void
    {
        foreach ($actions as $action) {
            auth()->user()->givePermissionTo(Permission::create(['name' => 'two-bins.'.$action, 'guard_name' => 'web']));
        }
    }

    public function test_scan_and_history(): void
    {
        $this->grant('scan', 'sent', 'scanned');
        $row = (object) [
            'ItemNo' => '019CHA-1502124', 'VariantCode' => '', 'UnitOfMeasure' => 'BASKET',
            'ReferenceNo' => self::INPUT['item_reference_no'], 'ItemDescription' => 'پیچ',
            'ARLocationCode' => 'LMRIL0011', 'ARQuantity' => 120, 'ARNoOfBasket' => 'BK1',
            'ARWorkCenterCode' => 'U03', 'ARWorkCenterShelf' => 'NEO-2-BIN',
            'ARConsumptionQty' => 0, 'BinCode' => 'TCJ211', 'WorkCenterLocationCode' => 'NEW',
            'ToProductionBinCode' => 'SUB', 'MakeDimensionValueCode' => 'LMR', 'AuxiliaryIndex5' => 27,
        ];
        $this->mock(ErpOdataClient::class)->shouldReceive('get')
            ->with('https://erp.test/TwoBin?$filter=ReferenceNo%20eq%20%27BK%27%271%262%27&$top=2')
            ->andReturn((object) ['value' => [$row]]);

        $this->postJson('/api/two-bins/scan', self::INPUT + ['scanner_id' => 43, 'send_at' => now()])
            ->assertCreated()->assertJsonPath('data.scanner.id', 42)->assertJsonPath('data.send_at', null)
            ->assertJsonPath('data.document_no', null)
            ->assertJsonPath('data.production_line.title', 'Line')->assertJsonMissingPath('data.data');
        $scan = TwoBin::query()->sole();
        $this->assertEquals((array) $row, $scan->data);
        $this->assertNull($scan->variant_code);
        $this->assertSame('0.000000', $scan->consumption_quantity);
        $this->assertSame('NEW', $scan->new_location_code);
        $this->postJson('/api/two-bins/scan', self::INPUT)->assertConflict();
        $this->getJson('/api/two-bins/scanned?production_line_id=1')->assertOk()->assertJsonPath('meta.total', 1);
        $this->getJson('/api/two-bins/sent')->assertOk()->assertJsonPath('meta.total', 0);

        $scan->forceFill(['send_at' => '2026-12-19 12:04:22', 'sender_id' => 43])->save();
        $this->getJson('/api/two-bins/scanned')->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson('/api/two-bins/sent')->assertOk()->assertJsonPath('data.0.sender.id', 43)
            ->assertJsonPath('data.0.document_no', 'ArianCore 1405-09-28 12:04:22')
            ->assertJsonPath('data.0.scanner.id', 42);
        $this->postJson('/api/two-bins/scan', self::INPUT)->assertCreated();
    }

    public function test_access_and_line_validation_precede_erp(): void
    {
        $this->mock(ErpOdataClient::class)->shouldNotReceive('get');
        $this->postJson('/api/two-bins/scan', self::INPUT)->assertForbidden();
        $this->getJson('/api/two-bins/sent')->assertForbidden();
        $this->getJson('/api/two-bins/scanned')->assertForbidden();
        $this->grant('scan');
        DB::table('production_lines')->update(['deleted_at' => now()]);
        $this->postJson('/api/two-bins/scan', self::INPUT)->assertUnprocessable()->assertJsonValidationErrors('production_line_id');
    }

    public function test_failed_or_ambiguous_lookup_does_not_create_scan(): void
    {
        $this->grant('scan');
        $this->mock(ErpOdataClient::class)->shouldReceive('get')->andReturn(
            false, (object) ['value' => []], (object) ['value' => [[], []]],
            (object) ['value' => [['ReferenceNo' => self::INPUT['item_reference_no']]]]
        );
        foreach ([502, 422, 409, 502] as $status) {
            $this->postJson('/api/two-bins/scan', self::INPUT)->assertStatus($status);
        }
        $this->assertDatabaseCount('two_bins', 0);
    }
}
