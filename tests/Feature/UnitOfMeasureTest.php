<?php

namespace Tests\Feature;

use App\Services\Erp\ErpOdataClient;
use Tests\Concerns\CreatesRestErpTables;
use Tests\TestCase;

class UnitOfMeasureTest extends TestCase
{
    use CreatesRestErpTables;

    private const PATH = '/api/units-of-measure/05C0293';

    public function test_active_user_without_permissions_receives_unique_pairs_across_pages(): void
    {
        $this->createRestErpTables();
        config(['erp.unit_of_measure' => 'https://erp.test/units']);
        $unit = ['Code' => 'PCS', 'Qty_per_Unit_of_Measure' => 1];
        $pack = ['Code' => 'PCS', 'Qty_per_Unit_of_Measure' => 12];
        $other = ['Code' => 'KG', 'Qty_per_Unit_of_Measure' => 1];
        $client = $this->mock(ErpOdataClient::class);
        $client->shouldReceive('get')->once()->with('https://erp.test/units?$filter=Item_No%20eq%20%2705C0293%27&$select=Code,Qty_per_Unit_of_Measure')
            ->andReturn((object) [
                'value' => [(object) ($unit + ['Item_No' => '05C0293', 'Height' => 0]), (object) $pack],
                '@odata.nextLink' => '?page=2',
            ]);
        $client->shouldReceive('get')->once()->with('https://erp.test/units?page=2')
            ->andReturn((object) ['value' => [(object) ($unit + ['Item_No' => '05C0293']), (object) $other]]);

        $this->getJson(self::PATH)->assertOk()->assertExactJson([$unit, $pack, $other]);
    }

    public function test_item_number_is_required_and_escaped_in_the_odata_filter(): void
    {
        $this->createRestErpTables();
        config(['erp.unit_of_measure' => 'https://erp.test/units']);
        $this->mock(ErpOdataClient::class)->shouldReceive('get')->once()
            ->with('https://erp.test/units?$filter=Item_No%20eq%20%27A%27%27B%26C%27&$select=Code,Qty_per_Unit_of_Measure')
            ->andReturn((object) ['value' => []]);

        $this->getJson('/api/units-of-measure')->assertNotFound();
        $this->getJson('/api/units-of-measure/A%27B%26C')->assertOk()->assertContent('[]');
    }

    public function test_guest_cannot_query_erp(): void
    {
        $this->mock(ErpOdataClient::class)->shouldNotReceive('get');
        $this->getJson(self::PATH)->assertUnauthorized();
    }

    public function test_empty_result_is_distinct_from_erp_failure_and_invalid_pagination(): void
    {
        $this->createRestErpTables();
        $this->mock(ErpOdataClient::class)->shouldReceive('get')->times(3)
            ->andReturn((object) ['value' => []], false, (object) ['value' => [], '@odata.nextLink' => 'https://other.test/']);
        $this->getJson(self::PATH)->assertOk()->assertContent('[]');
        $this->getJson(self::PATH)->assertStatus(502);
        $this->getJson(self::PATH)->assertStatus(502);
    }
}
