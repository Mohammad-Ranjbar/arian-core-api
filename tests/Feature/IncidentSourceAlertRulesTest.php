<?php

namespace Tests\Feature;

use App\Http\Controllers\VehicleFaultController;
use App\Http\Requests\VehicleFaultRequest;
use App\Http\Resources\VehicleIncidentResource;
use App\Jobs\IncidentSourceAlertDeliveryJob;
use App\Models\IncidentSourceAlertDelivery;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\IncidentSourceAlertService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class IncidentSourceAlertRulesTest extends TestCase
{
    private const API = '/api/incident-sources/alert-rules';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.foreign_key_constraints' => true,
            'cache.default' => 'array',
            'app.key' => 'base64:'.base64_encode(str_repeat('a', 32)),
            'incident_source_alerts.manager.email.enabled' => true,
        ]);
        DB::purge('sqlite');

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('mobile')->nullable();
            $table->string('email')->nullable();
            $table->boolean('is_active')->default(true);
            $table->softDeletes();
        });
        Schema::create('car_models', fn (Blueprint $table) => $table->id());
        Schema::create('production_tracking', function (Blueprint $table) {
            $table->id();
            $table->string('vin');
            $table->string('type');
            $table->softDeletes();
            $table->timestamps();
        });
        Schema::create('vehicle_incidents', function (Blueprint $table) {
            $table->id();
            foreach (['vin', 'vin_type', 'type', 'intensity', 'method', 'custom_location_type', 'location_type', 'production_type'] as $name) {
                $table->string($name)->nullable();
            }
            foreach (['element_id', 'incident_id', 'custom_location_id', 'production_tracking_id'] as $name) {
                $table->unsignedBigInteger($name)->nullable();
            }
            $table->softDeletes();
            $table->timestamps();
        });
        foreach ([
            '2023_10_29_103259_create_permission_tables.php',
            '2023_11_04_095658_create_incidents_table.php',
            '2023_11_04_105018_create_elements_table.php',
            '2023_11_04_123030_create_incident_sources_table.php',
            '2026_12_01_000000_create_incident_source_alert_tables.php',
            '2026_12_01_000001_add_channels_to_incident_source_alert_deliveries.php',
        ] as $migration) {
            (require database_path('migrations/'.$migration))->up();
        }
        DB::table('elements')->insert(['id' => 1, 'title' => 'قطعه', 'title_en' => 'Part', 'code' => '4402']);
        DB::table('incidents')->insert(['id' => 7, 'title' => 'ایراد', 'title_en' => 'Fault', 'code' => '0012']);
        DB::table('car_models')->insert([['id' => 1], ['id' => 2]]);
        DB::table('users')->insert([
            ['id' => 1, 'name' => 'کاربر', 'mobile' => null, 'email' => null, 'is_active' => true, 'deleted_at' => null],
            ['id' => 2, 'name' => 'سرپرست', 'mobile' => '09120000002', 'email' => null, 'is_active' => true, 'deleted_at' => null],
            ['id' => 3, 'name' => 'مدیر اول', 'mobile' => '09120000003', 'email' => 'manager@example.test', 'is_active' => true, 'deleted_at' => null],
            ['id' => 4, 'name' => 'مدیر دوم', 'mobile' => '09120000004', 'email' => null, 'is_active' => true, 'deleted_at' => null],
            ['id' => 5, 'name' => 'مدیر غیرفعال', 'mobile' => '09120000005', 'email' => null, 'is_active' => false, 'deleted_at' => null],
            ['id' => 6, 'name' => 'مدیر حذف‌شده', 'mobile' => '09120000006', 'email' => null, 'is_active' => true, 'deleted_at' => now()],
        ]);
        $user = User::findOrFail(1);
        foreach (['index', 'store', 'update', 'destroy'] as $action) {
            $user->givePermissionTo(Permission::create(['name' => 'incident-sources.alert-rules.'.$action, 'guard_name' => 'web']));
        }
        $this->actingAs($user);
    }

    public function test_rule_management_uses_catalog_ids_and_returns_current_catalog_details(): void
    {
        $this->getJson('/api/options/elements?q=4402&limit=10')->assertOk()
            ->assertExactJson([['id' => 1, 'title' => 'قطعه - 4402']]);
        $this->getJson('/api/options/incidents?q=0012&limit=10')->assertOk()
            ->assertExactJson([['id' => 7, 'title' => 'ایراد - 0012']]);
        $this->postJson(self::API, $this->payload(['element_id' => 7, 'incident_id' => 1]))
            ->assertUnprocessable()->assertJsonValidationErrors(['element_id', 'incident_id']);
        DB::table('incidents')->insert(['id' => 8, 'title' => 'ایراد حذف‌شده', 'title_en' => 'Deleted', 'code' => '0013', 'deleted_at' => now()]);
        $this->postJson(self::API, $this->payload(['incident_id' => 8]))
            ->assertUnprocessable()->assertJsonValidationErrors('incident_id');
        $this->postJson(self::API, $this->payload())->assertCreated()
            ->assertJsonPath('data.element_id', 1)->assertJsonPath('data.element', ['id' => 1, 'title' => 'قطعه', 'code' => '4402'])
            ->assertJsonPath('data.incident_id', 7)->assertJsonPath('data.incident', ['id' => 7, 'title' => 'ایراد', 'code' => '0012'])
            ->assertJsonPath('data.incident_code', '0012');
        $this->assertDatabaseHas('incident_source_alert_rules', ['element_id' => 1, 'incident_id' => 7]);
        $this->postJson(self::API, $this->payload())->assertUnprocessable()->assertJsonValidationErrors('incident_id');

        DB::table('incidents')->where('id', 7)->update(['title' => 'عنوان جدید ایراد', 'code' => '0014']);
        $this->putJson(self::API.'/1', $this->payload(['manager_message' => 'هشدار جدید']))
            ->assertOk()->assertJsonPath('data.manager_message', 'هشدار جدید')
            ->assertJsonPath('data.incident_id', 7)->assertJsonPath('data.incident.title', 'عنوان جدید ایراد')
            ->assertJsonPath('data.incident_code', '0014');
        $this->getJson(self::API)->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonCount(1, 'data.0.supervisors')
            ->assertJsonCount(2, 'data.0.managers')
            ->assertDontSee('09120000002')
            ->assertDontSee('manager@example.test');
        $this->actingAs(User::findOrFail(2));
        $this->getJson(self::API)->assertForbidden();
        $this->deleteJson(self::API.'/1')->assertForbidden();
        $this->actingAs(User::findOrFail(1));
        $this->deleteJson(self::API.'/1')->assertNoContent();
    }

    public function test_recipients_are_separate_user_lists_and_can_be_replaced_or_cleared_independently(): void
    {
        $this->getJson(self::API.'/recipients?'.http_build_query(['q' => 'مدیر']))->assertOk()
            ->assertExactJson(['data' => [['id' => 3, 'name' => 'مدیر اول'], ['id' => 4, 'name' => 'مدیر دوم']]]);
        $this->postJson(self::API, $this->payload(['supervisor_ids' => [6], 'manager_ids' => [3, 3]]))
            ->assertUnprocessable()->assertJsonValidationErrors(['supervisor_ids.0', 'manager_ids.1']);
        $this->postJson(self::API, $this->payload(['supervisor_ids' => [2, 3]]))->assertCreated()
            ->assertJsonCount(2, 'data.supervisors')->assertJsonCount(2, 'data.managers');
        $this->assertDatabaseCount('incident_source_alert_recipients', 4);

        $update = $this->payload(['manager_ids' => [4]]);
        unset($update['supervisor_ids']);
        $this->putJson(self::API.'/1', $update)->assertOk()
            ->assertJsonCount(2, 'data.supervisors')->assertJsonPath('data.managers', [['id' => 4, 'name' => 'مدیر دوم']]);
        $this->putJson(self::API.'/1', $update + ['supervisor_ids' => []])->assertOk()
            ->assertJsonPath('data.supervisors', [])->assertJsonCount(1, 'data.managers');
        $this->assertDatabaseCount('incident_source_alert_recipients', 1);
        $this->actingAs(User::findOrFail(2));
        $this->getJson(self::API.'/recipients')->assertForbidden();
    }

    public function test_only_new_matching_faults_count_and_each_audience_crosses_its_threshold_once(): void
    {
        $this->submitFault('historical');
        $this->postJson(self::API, $this->payload())->assertCreated();
        $this->submitFault('wrong-level', intensity: 'V2');
        $this->submitFault('a');
        $this->submitFault('a', duplicate: true);
        $this->assertDatabaseHas('incident_source_alert_rules', ['id' => 1, 'match_count' => 1]);
        $this->assertDatabaseCount('incident_source_alert_deliveries', 0);

        $this->submitFault('b', modelId: 2);
        $this->assertDatabaseCount('incident_source_alert_deliveries', 1);
        $this->submitFault('c');
        $this->submitFault('d');
        $this->assertDatabaseCount('incident_source_alert_deliveries', 4);
        $this->assertDatabaseHas('incident_source_alert_deliveries', ['audience' => 'supervisor', 'channel' => 'sms', 'message' => 'هشدار سرپرست']);
        $this->assertDatabaseHas('incident_source_alert_deliveries', ['audience' => 'manager', 'channel' => 'email', 'message' => 'هشدار مدیر']);

        $this->patchJson(self::API.'/1/status', ['is_active' => false])->assertOk()->assertJsonPath('data.match_count', 4);
        $this->submitFault('disabled');
        $this->patchJson(self::API.'/1/status', ['is_active' => true])->assertOk()->assertJsonPath('data.match_count', 0);
        $this->submitFault('e');
        $this->patchJson(self::API.'/1/status', ['is_active' => true])->assertOk()->assertJsonPath('data.match_count', 1);
        $this->submitFault('f');
        $this->assertDatabaseHas('incident_source_alert_deliveries', ['activation' => 2, 'audience' => 'supervisor', 'status' => 'pending']);
        $this->assertDatabaseCount('incident_source_alert_deliveries', 5);
    }

    public function test_queued_sms_and_email_use_current_user_contacts_and_skip_removed_recipients(): void
    {
        $this->postJson(self::API, $this->payload())->assertCreated();
        $this->submitFault('a');
        $this->submitFault('b');
        $this->submitFault('c');
        $this->putJson(self::API.'/1', $this->payload(['manager_ids' => [3]]))->assertOk();
        DB::table('users')->where('id', 3)->update(['mobile' => '09120000103', 'email' => 'updated@example.test']);
        $legacy = IncidentSourceAlertDelivery::query()->create([
            'rule_id' => 1, 'activation' => 1, 'audience' => 'manager', 'channel' => 'email', 'message' => 'هشدار قبلی',
        ]);

        Queue::fake();
        $this->artisan('incident-sources:dispatch-alerts')->assertSuccessful();
        Queue::assertPushedOn('sms', IncidentSourceAlertDeliveryJob::class);
        Queue::assertPushedOn('default', IncidentSourceAlertDeliveryJob::class);
        Queue::assertPushed(IncidentSourceAlertDeliveryJob::class, 5);

        config(['sms.tsms.json_url' => 'https://sms.test/send', 'mail.default' => 'array']);
        Http::preventStrayRequests();
        Http::fake(['sms.test/*' => Http::response([])]);
        $alerts = app(IncidentSourceAlertService::class);
        $managerSms = IncidentSourceAlertDelivery::query()->where('audience', 'manager')
            ->where('channel', 'sms')->get()->keyBy('user_id');
        $email = IncidentSourceAlertDelivery::query()->where('channel', 'email')->where('user_id', 3)->sole();
        foreach ([$managerSms[3], $managerSms[3], $managerSms[4], $email, $email, $legacy] as $delivery) {
            (new IncidentSourceAlertDeliveryJob($delivery->id, $delivery->channel))->handle($alerts);
        }

        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => $request['mobile'] === ['09120000103'] && $request['msg'] === ['هشدار مدیر']);
        $messages = Mail::mailer('array')->getSymfonyTransport()->messages();
        $this->assertCount(1, $messages);
        $message = $messages->first()->getOriginalMessage();
        $this->assertSame('updated@example.test', $message->getTo()[0]->getAddress());
        $this->assertSame('هشدار منشأ ایراد', $message->getSubject());
        $this->assertSame('هشدار مدیر', $message->getTextBody());
        $this->assertSame('sent', $managerSms[3]->fresh()->status);
        $this->assertSame('cancelled', $managerSms[4]->fresh()->status);
        $this->assertSame('sent', $email->fresh()->status);
        $this->assertSame('cancelled', $legacy->fresh()->status);
    }

    public function test_only_enabled_channels_and_valid_active_user_contacts_create_deliveries(): void
    {
        config([
            'incident_source_alerts.supervisor.sms.enabled' => false,
            'incident_source_alerts.supervisor.email.enabled' => true,
        ]);
        DB::table('users')->where('id', 2)->update(['email' => 'invalid']);
        DB::table('users')->where('id', 5)->update(['email' => 'inactive@example.test']);
        $this->postJson(self::API, $this->payload(['supervisor_ids' => [2, 5]]))->assertCreated();
        $this->submitFault('a');
        $this->submitFault('b');
        $this->assertDatabaseCount('incident_source_alert_deliveries', 0);

        DB::table('users')->where('id', 2)->update(['email' => 'supervisor@example.test']);
        $this->submitFault('c');
        $this->assertSame(['email'], IncidentSourceAlertDelivery::query()->where('audience', 'supervisor')->pluck('channel')->all());
        $delivery = IncidentSourceAlertDelivery::query()->where('audience', 'supervisor')->sole();
        $this->assertSame(2, $delivery->user_id);
        config(['incident_source_alerts.supervisor.email.enabled' => false]);
        (new IncidentSourceAlertDeliveryJob($delivery->id, $delivery->channel))->handle(app(IncidentSourceAlertService::class));
        $this->assertSame('cancelled', $delivery->fresh()->status);
    }

    private function payload(array $overrides = []): array
    {
        return array_replace([
            'element_id' => 1, 'incident_id' => 7, 'intensity' => 'V1+',
            'supervisor_threshold' => 1, 'supervisor_message' => 'هشدار سرپرست', 'supervisor_ids' => [2],
            'manager_threshold' => 2, 'manager_message' => 'هشدار مدیر', 'manager_ids' => [3, 4],
        ], $overrides);
    }

    private function submitFault(string $vin, int $modelId = 1, string $intensity = 'V1+', bool $duplicate = false): void
    {
        DB::table('production_tracking')->insert(['vin' => $vin, 'type' => 'enter', 'created_at' => now()]);
        $vehicle = new Vehicle(['vin' => $vin, 'data' => ['ItemType' => 'car']]);
        $vehicle->setRelation('carModel', (object) ['id' => $modelId]);
        $request = Mockery::mock(VehicleFaultRequest::class);
        $request->shouldReceive('validated')->once()->andReturn([
            'vin' => $vin, 'element_id' => 1, 'incident_id' => 7, 'type' => 'evaluation', 'intensity' => $intensity,
            'location' => ['custom_location_id' => $modelId, 'custom_location_type' => 'location'],
        ]);
        $response = app(VehicleFaultController::class)->submit($request, $vehicle);

        if ($duplicate) {
            $this->assertStringContainsString('ایراد و قطعه انتخابی موجود است', $response->getData()->message);

            return;
        }
        $this->assertInstanceOf(VehicleIncidentResource::class, $response, $response instanceof VehicleIncidentResource ? '' : $response->getContent());
    }
}
