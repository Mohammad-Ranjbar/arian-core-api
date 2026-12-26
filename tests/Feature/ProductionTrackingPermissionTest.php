<?php

namespace Tests\Feature;

use App\Http\Middleware\AccessVehicleMiddleware;
use App\Models\Vehicle;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Permission;
use Tests\Concerns\CreatesRestErpTables;
use Tests\TestCase;

class ProductionTrackingPermissionTest extends TestCase
{
    use CreatesRestErpTables;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createRestErpTables();
        $this->withoutMiddleware(AccessVehicleMiddleware::class);
        Route::bind('vehicle', fn ($vin) => new Vehicle(['vin' => $vin]));
        foreach (['production_lines', 'stations'] as $modelType) {
            Schema::create($modelType, fn (Blueprint $table) => $table->id());
        }
    }

    public function test_permission_update_registers_the_three_tracking_operations(): void
    {
        $this->artisan('permission:update')->assertSuccessful();

        foreach (['enter', 'exit', 'pbs'] as $type) {
            $this->assertDatabaseHas('permissions', [
                'name' => "production-tracking.{$type}",
                'guard_name' => 'web',
            ]);
        }
        $this->assertSame(3, Permission::query()->where('name', 'like', 'production-tracking.%')->count());
    }

    public static function permissions(): array
    {
        return [
            ['production-tracking.enter', 'enter'],
            ['production-tracking.exit', 'exit'],
            ['production-tracking.pbs', 'pbs'],
            ['production-tracking.production_lines', null],
            ['production-tracking.stations.enter', null],
        ];
    }

    #[DataProvider('permissions')]
    public function test_only_the_matching_operation_reaches_validation(string $permission, ?string $allowed): void
    {
        Auth::user()->givePermissionTo(Permission::create(['name' => $permission, 'guard_name' => 'web']));

        foreach (['production_lines', 'stations'] as $modelType) {
            foreach (['enter', 'exit', 'pbs'] as $type) {
                $response = $this->postJson('/api/production-tracking/TESTVIN', [
                    'model_type' => $modelType,
                    'model_id' => 999,
                    'type' => $type,
                ]);

                if ($type === $allowed) {
                    $response->assertUnprocessable()->assertJsonValidationErrors('model_id');
                } else {
                    $response->assertForbidden();
                }
            }
        }
    }

    public function test_invalid_model_type_is_rejected_before_the_exists_query(): void
    {
        Auth::user()->givePermissionTo(Permission::create(['name' => 'production-tracking.enter', 'guard_name' => 'web']));

        $this->postJson('/api/production-tracking/TESTVIN', [
            'model_type' => 'unknown_table',
            'model_id' => 1,
            'type' => 'enter',
        ])->assertUnprocessable()->assertJsonValidationErrors('model_type');
    }
}
