<?php

namespace Tests\Feature;

use App\Http\Controllers\VehicleFaultController;
use App\Http\Requests\VehicleFaultRequest;
use App\Models\Vehicle;
use App\Models\VehicleIncident;
use App\Repositories\IncidentSourceRepository;
use App\Repositories\VehicleIncidentRepository;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Tests\TestCase;

class VehicleFaultLocationTypeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        Schema::create('production_tracking', function (Blueprint $table) {
            $table->id();
            $table->string('vin');
            $table->string('type');
            $table->softDeletes();
            $table->timestamps();
        });
        Schema::create('vehicle_incidents', function (Blueprint $table) {
            $table->id();
            $table->string('vin')->nullable();
            $table->string('vin_type')->nullable();
            $table->unsignedBigInteger('element_id')->nullable();
            $table->unsignedBigInteger('incident_id')->nullable();
            $table->string('type')->nullable();
            $table->softDeletes();
        });
        DB::table('vehicle_incidents')->insert(['id' => 1]);
        $this->migration()->up();
    }

    public function test_migration_preserves_existing_rows_and_adds_an_index(): void
    {
        $this->assertNull(DB::table('vehicle_incidents')->where('id', 1)->value('location_type'));
        $indexes = DB::select("PRAGMA index_list('vehicle_incidents')");
        $this->assertContains('vehicle_incidents_location_type_index', array_column($indexes, 'name'));
        $this->migration()->down();
        $this->assertFalse(Schema::hasColumn('vehicle_incidents', 'location_type'));
    }

    public function test_submitting_fault_uses_exit_status_at_registration_time(): void
    {
        $vehicle = new Vehicle(['vin' => 'VIN1', 'data' => ['ItemType' => 'car']]);
        $vehicle->setRelation('carModel', (object) ['id' => 1]);
        $request = Mockery::mock(VehicleFaultRequest::class);
        $request->shouldReceive('validated')->twice()->andReturn([
            'vin' => 'VIN1', 'element_id' => 1, 'incident_id' => 1, 'type' => 'evaluation',
            'location' => ['custom_location_id' => 1, 'custom_location_type' => 'location'],
        ]);
        $sources = Mockery::mock(IncidentSourceRepository::class);
        $sources->shouldReceive('upsert')->twice();
        $repository = Mockery::mock(VehicleIncidentRepository::class);
        $repository->shouldReceive('store')->once()->with(Mockery::on(fn ($data) => $data['location_type'] === 'dpu_off'))->andReturn(new VehicleIncident());
        $repository->shouldReceive('store')->once()->with(Mockery::on(fn ($data) => $data['location_type'] === 'dpu_in'))->andReturn(new VehicleIncident());
        $controller = new VehicleFaultController($repository, $sources);
        DB::table('production_tracking')->insert(['vin' => 'VIN1', 'type' => 'enter', 'created_at' => now()]);
        $this->assertFalse($vehicle->is_exit);
        $controller->submit($request, $vehicle);
        DB::table('production_tracking')->insert(['vin' => 'VIN1', 'type' => 'exit', 'created_at' => now()]);
        $this->assertTrue($vehicle->is_exit);
        $controller->submit($request, $vehicle);
        DB::table('production_tracking')->where('type', 'exit')->update(['deleted_at' => now()]);
        $this->assertFalse($vehicle->is_exit);
    }

    private function migration(): \Illuminate\Database\Migrations\Migration
    {
        return require database_path('migrations/2026_11_29_000000_add_location_type_to_vehicle_incidents_table.php');
    }
}
