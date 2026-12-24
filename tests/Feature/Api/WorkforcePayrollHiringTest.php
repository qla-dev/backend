<?php

namespace Tests\Feature\Api;

use App\Models\Company;
use App\Models\Role;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class WorkforcePayrollHiringTest extends TestCase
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

    public function test_payroll_run_totals_its_items_on_execute(): void
    {
        [$owner, $token] = $this->registerCompany('owner');
        $company = Company::query()->create(['owner_user_id' => $owner, 'name' => 'Ex', 'slug' => 'ex', 'country_code' => 'BA']);

        $run = $this->withToken($token)->postJson('/api/payroll-runs', ['period' => '2026-01', 'label' => 'January'])
            ->assertCreated()->assertJsonPath('data.status', 'draft')->json('data.id');

        $this->withToken($token)->postJson('/api/payroll-items', [
            'payroll_run_id' => $run, 'user_id' => $owner,
            'gross' => 3000, 'deductions' => 900, 'net' => 2100,
            'wages' => [['code' => 'BASE', 'amount' => 3000], ['code' => 'TAX', 'amount' => -900]],
        ])->assertCreated()->assertJsonPath('data.company_id', $company->id);

        $executed = $this->withToken($token)->postJson("/api/payroll-runs/{$run}/execute")
            ->assertOk()->assertJsonPath('data.status', 'calculated')->assertJsonPath('data.totals.employees', 1);
        self::assertEqualsWithDelta(2100, (float) $executed->json('data.totals.net'), 0.001);

        $this->withToken($token)->getJson("/api/payroll-runs/{$run}")
            ->assertOk()->assertJsonCount(1, 'data.items');
    }

    public function test_hiring_workflow_advances_approves_and_keeps_an_audit_trail(): void
    {
        [$owner, $token] = $this->registerCompany('owner');
        Company::query()->create(['owner_user_id' => $owner, 'name' => 'Ex', 'slug' => 'ex', 'country_code' => 'BA']);

        $created = $this->withToken($token)->postJson('/api/hiring-workflows', [
            'candidate_name' => 'Ana Horvat', 'hire_type' => 'driver',
            'payload' => ['demographic' => ['firstName' => 'Ana']],
        ])->assertCreated()
            ->assertJsonPath('data.stage', 1)
            ->assertJsonPath('data.status', 'in_progress')
            ->assertJsonCount(1, 'data.events');
        $id = $created->json('data.id');
        self::assertStringStartsWith('W-', (string) $created->json('data.reference'));

        $this->withToken($token)->postJson("/api/hiring-workflows/{$id}/advance", ['message' => 'Docs verified'])
            ->assertOk()->assertJsonPath('data.stage', 2)->assertJsonCount(2, 'data.events');

        $this->withToken($token)->postJson("/api/hiring-workflows/{$id}/approve", ['message' => 'Welcome aboard'])
            ->assertOk()->assertJsonPath('data.status', 'approved')->assertJsonCount(3, 'data.events');

        [, $intruderToken] = $this->registerCompany('intruder');
        $this->app['auth']->forgetGuards();
        $this->withToken($intruderToken)->getJson("/api/hiring-workflows/{$id}")->assertNotFound();
    }

    public function test_offboarding_case_advances_and_completes(): void
    {
        [$owner, $token] = $this->registerCompany('owner');
        Company::query()->create(['owner_user_id' => $owner, 'name' => 'Ex', 'slug' => 'ex', 'country_code' => 'BA']);

        $id = $this->withToken($token)->postJson('/api/offboarding-cases', [
            'user_id' => $owner, 'departure_type' => 'resignation', 'last_day' => '2026-02-28',
            'checklist' => [['task' => 'Return keys', 'done' => false]],
        ])->assertCreated()->assertJsonPath('data.stage', 1)->assertJsonPath('data.status', 'in_progress')->json('data.id');

        $this->withToken($token)->postJson("/api/offboarding-cases/{$id}/advance")
            ->assertOk()->assertJsonPath('data.stage', 2);
        $this->withToken($token)->postJson("/api/offboarding-cases/{$id}/complete")
            ->assertOk()->assertJsonPath('data.status', 'completed');
    }

    public function test_offboarding_case_cancel_closes_it_and_blocks_foreign_managers(): void
    {
        [$owner, $token] = $this->registerCompany('owner');
        Company::query()->create(['owner_user_id' => $owner, 'name' => 'Ex', 'slug' => 'ex', 'country_code' => 'BA']);

        $id = $this->withToken($token)->postJson('/api/offboarding-cases', [
            'user_id' => $owner, 'departure_type' => 'dismissal', 'last_day' => '2026-03-31',
        ])->assertCreated()->assertJsonPath('data.status', 'in_progress')->json('data.id');

        // An owner of another company cannot reach, let alone cancel, this case.
        [, $intruderToken] = $this->registerCompany('intruder');
        $this->app['auth']->forgetGuards();
        $this->withToken($intruderToken)->postJson("/api/offboarding-cases/{$id}/cancel")->assertNotFound();

        // The owner cancels it; the case closes as cancelled.
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->postJson("/api/offboarding-cases/{$id}/cancel")
            ->assertOk()->assertJsonPath('data.status', 'cancelled');

        // A closed case rejects further stage changes.
        $this->withToken($token)->postJson("/api/offboarding-cases/{$id}/advance")
            ->assertStatus(422);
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
