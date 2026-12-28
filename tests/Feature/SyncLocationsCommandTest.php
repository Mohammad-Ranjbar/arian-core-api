<?php

namespace Tests\Feature;

use App\Models\Location;
use App\Services\Erp\ErpOdataClient;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SyncLocationsCommandTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('locations', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('code')->unique();
            $table->timestamps();
        });
        (require database_path('migrations/2026_12_28_000000_add_reference_to_locations_table.php'))->up();
        config(['erp.locations' => 'http://erp.test/locations']);
    }

    public function test_sync_preserves_existing_titles_and_creates_locations_across_pages(): void
    {
        Location::query()->create(['code' => 'A', 'title' => 'عنوان قبلی', 'reference' => 'قدیمی']);
        $client = $this->mock(ErpOdataClient::class);
        $client->shouldReceive('get')->once()->with('http://erp.test/locations')->andReturn((object) [
            'value' => [(object) ['Code' => 'A', 'Name' => 'نام جدید']],
            '@odata.nextLink' => 'http://erp.test/page2',
        ]);
        $client->shouldReceive('get')->once()->with('http://erp.test/page2')->andReturn((object) [
            'value' => [(object) ['Code' => 'B', 'Name' => 'مکان جدید']],
        ]);

        $this->artisan('app:sync-locations')->assertExitCode(0);
        $this->assertDatabaseHas('locations', ['code' => 'A', 'title' => 'عنوان قبلی', 'reference' => 'نام جدید']);
        $this->assertDatabaseHas('locations', ['code' => 'B', 'title' => 'مکان جدید', 'reference' => 'مکان جدید']);
    }

    public function test_failure_on_a_later_page_does_not_save_earlier_pages(): void
    {
        $client = $this->mock(ErpOdataClient::class);
        $client->shouldReceive('get')->once()->with('http://erp.test/locations')->andReturn((object) [
            'value' => [(object) ['Code' => 'A', 'Name' => 'نام']],
            '@odata.nextLink' => 'http://erp.test/page2',
        ]);
        $client->shouldReceive('get')->once()->with('http://erp.test/page2')->andReturn(false);

        $this->artisan('app:sync-locations')->assertExitCode(1);
        $this->assertDatabaseCount('locations', 0);
    }
}
