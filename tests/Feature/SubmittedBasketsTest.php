<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Tests\Concerns\CreatesRestErpTables;
use Tests\TestCase;

class SubmittedBasketsTest extends TestCase
{
    use CreatesRestErpTables;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createRestErpTables();
        (require database_path('migrations/2024_08_11_134401_alter_basket_table.php'))->up();
        Schema::create('stations', function (Blueprint $table) {
            $table->id();
            $table->softDeletes();
        });
        Schema::create('station_user', function (Blueprint $table) {
            $table->unsignedBigInteger('station_id');
            $table->unsignedBigInteger('user_id');
            $table->json('data')->nullable();
        });
    }

    public function test_submitted_baskets_require_their_own_permission(): void
    {
        User::findOrFail(42)->givePermissionTo(Permission::create(['name' => 'baskets.index', 'guard_name' => 'web']));

        $this->getJson('/api/baskets/submitted?options=1')->assertForbidden();
    }

    public function test_submitted_baskets_are_paginated_and_filtered_across_users(): void
    {
        User::findOrFail(42)->givePermissionTo(Permission::create(['name' => 'baskets.submitted', 'guard_name' => 'web']));

        DB::table('baskets')->insert([
            ['id' => 1, 'code' => '001', 'user_id' => 42, 'status' => 'submitted', 'deleted_at' => null],
            ['id' => 2, 'code' => '001', 'user_id' => 43, 'status' => 'submitted', 'deleted_at' => null],
            ['id' => 3, 'code' => '001', 'user_id' => 43, 'status' => 'submitted', 'deleted_at' => null],
            ['id' => 4, 'code' => '0012', 'user_id' => 43, 'status' => 'submitted', 'deleted_at' => null],
            ['id' => 5, 'code' => '001', 'user_id' => 43, 'status' => 'new', 'deleted_at' => null],
            ['id' => 6, 'code' => '001', 'user_id' => 43, 'status' => 'send', 'deleted_at' => null],
            ['id' => 7, 'code' => '001', 'user_id' => 43, 'status' => 'submitted', 'deleted_at' => now()],
        ]);

        $this->getJson('/api/baskets/submitted')->assertOk()->assertJsonPath('meta.total', 4);
        $this->getJson('/api/baskets/submitted?code=001')->assertOk()->assertJsonPath('meta.total', 3);
        $this->getJson('/api/baskets/submitted?user_id=43')->assertOk()->assertJsonPath('meta.total', 3);

        $response = $this->getJson('/api/baskets/submitted?code=001&user_id=43&per_page=1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', 3)
            ->assertJsonPath('data.0.status', 'submitted')
            ->assertJsonPath('data.0.user.id', 43)
            ->assertJsonPath('meta.total', 2);

        $this->getJson($response->json('links.next'))
            ->assertOk()
            ->assertJsonPath('data.0.id', 2)
            ->assertJsonPath('meta.total', 2);

        User::findOrFail(43)->delete();
        $this->getJson('/api/baskets/submitted?user_id=43')
            ->assertOk()
            ->assertJsonPath('data.0.user', null);

        $this->getJson('/api/baskets/submitted?code[]=001&user_id=0&per_page=101&page=0')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['code', 'user_id', 'per_page', 'page']);
    }
}
