<?php

namespace Tests\Feature\Api;

use App\Models\Company;
use App\Models\Role;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class WorkforceTimeShiftTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $connection = DB::connection();
        self::assertSame('sqlite', $connection->getDriverName());
        self::assertSame(':memory:', $connection->getDatabaseName());
        $this->artisan('migrate', ['--no-interaction' => true])->assertSuccessful();
        Role::query()->create(['name' => 'company', 'label' => 'Company']);
    }

    public function test_time_entry_derives_hours_and_stays_company_scoped(): void
    {
        [$owner, $token] = $this->registerCompany('owner');
        $company = Company::query()->create(['owner_user_id' => $owner, 'name' => 'Ex', 'slug' => 'ex', 'country_code' => 'BA']);

        $entry = $this->withToken($token)->postJson('/api/time-entries', [
            'user_id' => $owner, 'work_date' => '2026-01-05',
            'started_at' => '08:00', 'ended_at' => '16:30', 'break_minutes' => 30, 'km' => 120,
        ])->assertCreated()->assertJsonPath('data.company_id', $company->id);
        // 08:00..16:30 is 510 minutes, minus a 30 minute break = 8.0 hours.
        self::assertEqualsWithDelta(8.0, (float) $entry->json('data.hours'), 0.001);

        $this->withToken($token)->getJson("/api/time-entries?user_id={$owner}")
            ->assertOk()->assertJsonPath('meta.total', 1);

        [, $intruderToken] = $this->registerCompany('intruder');
        $this->app['auth']->forgetGuards();
        $this->withToken($intruderToken)->getJson('/api/time-entries')
            ->assertOk()->assertJsonPath('meta.total', 0);
    }

    public function test_shift_assignment_requires_an_own_shift_type(): void
    {
        [$owner, $token] = $this->registerCompany('owner');
        Company::query()->create(['owner_user_id' => $owner, 'name' => 'Ex', 'slug' => 'ex', 'country_code' => 'BA']);
        $type = $this->withToken($token)->postJson('/api/shift-types', [
            'name' => 'Early', 'code' => 'E', 'start_time' => '06:00', 'end_time' => '14:00', 'color' => '#38bdf8',
        ])->assertCreated()->json('data.id');

        $this->withToken($token)->postJson('/api/shift-assignments', [
            'user_id' => $owner, 'shift_type_id' => $type, 'work_date' => '2026-01-07',
        ])->assertCreated()->assertJsonPath('data.shift_type_id', $type);

        // A rival company's type cannot be assigned here.
        [$rival, $rivalToken] = $this->registerCompany('rival');
        $rivalCompany = Company::query()->create(['owner_user_id' => $rival, 'name' => 'Rv', 'slug' => 'rv', 'country_code' => 'BA']);
        $this->app['auth']->forgetGuards();
        $foreign = $this->withToken($rivalToken)->postJson('/api/shift-types', ['name' => 'Night'])
            ->assertCreated()->assertJsonPath('data.company_id', $rivalCompany->id)->json('data.id');

        $this->app['auth']->forgetGuards();
        $this->withToken($token)->postJson('/api/shift-assignments', [
            'user_id' => $owner, 'shift_type_id' => $foreign, 'work_date' => '2026-01-08',
        ])->assertStatus(422)->assertJsonValidationErrors('shift_type_id');
    }

    private function registerCompany(string $username): array
    {
        $result = $this->postJson('/api/auth/register', [
            'role' => 'company', 'name' => $username, 'username' => $username,
            'email' => "{$username}@example.test", 'password' => 'fixture-password',
        ])->assertCreated();

        return [$result->json('data.user.id'), $result->json('data.token')];
    }
}
