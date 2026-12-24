<?php

namespace Tests\Feature\Api;

use App\Models\Company;
use App\Models\Role;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class WorkforceLeaveTest extends TestCase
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

    public function test_leave_types_and_requests_are_company_scoped_and_reviewable(): void
    {
        [$owner, $token] = $this->registerCompany('owner');
        $company = Company::query()->create([
            'owner_user_id' => $owner, 'name' => 'Example', 'slug' => 'example', 'country_code' => 'BA',
        ]);

        $type = $this->withToken($token)->postJson('/api/leave-types', [
            'name' => 'Annual leave', 'code' => 'ANNUAL', 'paid' => true, 'default_days' => 20, 'color' => '#22c55e',
        ])->assertCreated()->assertJsonPath('data.company_id', $company->id)->json('data.id');

        // Mon 2026-01-05 .. Fri 2026-01-09 = five working days, derived server-side.
        $created = $this->withToken($token)->postJson('/api/leave-requests', [
            'user_id' => $owner, 'leave_type_id' => $type,
            'start_date' => '2026-01-05', 'end_date' => '2026-01-09', 'reason' => 'Holiday',
        ])->assertCreated()
            ->assertJsonPath('data.company_id', $company->id)
            ->assertJsonPath('data.status', 'pending');
        $requestId = $created->json('data.id');
        self::assertEqualsWithDelta(5, (float) $created->json('data.days'), 0.001);

        $this->withToken($token)->getJson('/api/leave-requests')
            ->assertOk()->assertJsonPath('meta.total', 1);
        $this->withToken($token)->getJson("/api/leave-requests?user_id={$owner}&status=pending")
            ->assertOk()->assertJsonPath('meta.total', 1);

        $this->withToken($token)->postJson("/api/leave-requests/{$requestId}/approve", ['review_note' => 'Enjoy'])
            ->assertOk()
            ->assertJsonPath('data.status', 'approved')
            ->assertJsonPath('data.reviewed_by', $owner)
            ->assertJsonPath('data.review_note', 'Enjoy');

        // A manager of another company sees and reaches nothing here.
        [, $intruderToken] = $this->registerCompany('intruder');
        $this->app['auth']->forgetGuards();
        $this->withToken($intruderToken)->getJson('/api/leave-requests')
            ->assertOk()->assertJsonPath('meta.total', 0);
        $this->withToken($intruderToken)->getJson("/api/leave-requests/{$requestId}")
            ->assertNotFound();
        $this->withToken($intruderToken)->postJson("/api/leave-requests/{$requestId}/approve")
            ->assertNotFound();
    }

    public function test_leave_request_rejects_a_foreign_leave_type(): void
    {
        [$owner, $token] = $this->registerCompany('owner');
        Company::query()->create(['owner_user_id' => $owner, 'name' => 'Example', 'slug' => 'example', 'country_code' => 'BA']);

        [$other, $otherToken] = $this->registerCompany('rival');
        $rival = Company::query()->create(['owner_user_id' => $other, 'name' => 'Rival', 'slug' => 'rival', 'country_code' => 'BA']);
        $foreignType = $this->withToken($otherToken)->postJson('/api/leave-types', ['name' => 'Annual leave'])
            ->assertCreated()->assertJsonPath('data.company_id', $rival->id)->json('data.id');

        $this->app['auth']->forgetGuards();
        $this->withToken($token)->postJson('/api/leave-requests', [
            'user_id' => $owner, 'leave_type_id' => $foreignType,
            'start_date' => '2026-01-05', 'end_date' => '2026-01-06',
        ])->assertStatus(422)->assertJsonValidationErrors('leave_type_id');
    }

    public function test_workforce_reads_require_company_management_not_mere_membership(): void
    {
        [$owner, $token] = $this->registerCompany('owner');
        $company = Company::query()->create([
            'owner_user_id' => $owner, 'name' => 'Example', 'slug' => 'example', 'country_code' => 'BA',
        ]);
        $type = $this->withToken($token)->postJson('/api/leave-types', ['name' => 'Annual leave'])
            ->assertCreated()->json('data.id');
        $requestId = $this->withToken($token)->postJson('/api/leave-requests', [
            'user_id' => $owner, 'leave_type_id' => $type,
            'start_date' => '2026-01-05', 'end_date' => '2026-01-06',
        ])->assertCreated()->json('data.id');

        // A plain, active member who does not manage the company must not read sensitive workforce
        // data, and cannot create against it either - membership alone is not the management gate.
        [$memberId, $memberToken] = $this->registerCompany('member');
        DB::table('company_user')->insert([
            'company_id' => $company->id, 'user_id' => $memberId, 'status' => 'active',
        ]);
        $this->app['auth']->forgetGuards();
        $this->withToken($memberToken)->getJson('/api/leave-requests')
            ->assertOk()->assertJsonPath('meta.total', 0);
        $this->withToken($memberToken)->getJson("/api/leave-requests/{$requestId}")
            ->assertNotFound();
        $this->withToken($memberToken)->postJson('/api/leave-requests', [
            'user_id' => $memberId, 'leave_type_id' => $type,
            'start_date' => '2026-01-05', 'end_date' => '2026-01-06',
        ])->assertStatus(422)->assertJsonValidationErrors('company_id');
    }

    public function test_leave_request_rejects_an_employee_outside_the_company(): void
    {
        [$owner, $token] = $this->registerCompany('owner');
        Company::query()->create(['owner_user_id' => $owner, 'name' => 'Example', 'slug' => 'example', 'country_code' => 'BA']);
        $type = $this->withToken($token)->postJson('/api/leave-types', ['name' => 'Annual leave'])
            ->assertCreated()->json('data.id');

        // A real user who is not a member of this company may not be the subject of its leave.
        [$outsider] = $this->registerCompany('outsider');
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->postJson('/api/leave-requests', [
            'user_id' => $outsider, 'leave_type_id' => $type,
            'start_date' => '2026-01-05', 'end_date' => '2026-01-06',
        ])->assertStatus(422)->assertJsonValidationErrors('user_id');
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
