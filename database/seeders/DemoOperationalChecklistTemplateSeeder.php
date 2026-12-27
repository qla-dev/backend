<?php

namespace Database\Seeders;

use App\Services\Accounting\BusinessWorkspace;
use App\Services\Ops\OperationsPlan;
use App\Services\Ops\TransportFlow;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/** Add missing standard checklist templates for the two demo companies. */
final class DemoOperationalChecklistTemplateSeeder extends Seeder
{
    public function run(OperationsPlan $plans): void
    {
        $slugs = ['freightbook-logistics-hub', 'freightbook-warehousing-co'];
        $companies = DB::table('companies')->whereIn('slug', $slugs)->get(['id', 'slug', 'owner_user_id'])->keyBy('slug');
        $missing = array_diff($slugs, $companies->keys()->all());
        if ($missing) {
            throw new \RuntimeException('Missing demo companies: '.implode(', ', $missing));
        }

        foreach ($companies as $company) {
            DB::transaction(function () use ($company, $plans): void {
                BusinessWorkspace::lock((int) $company->id);
                $versions = DB::table('ops_checklist_versions')->where('company_id', $company->id);
                $version = (int) $versions->max('version');

                foreach (TransportFlow::MODES as $mode) {
                    if ((clone $versions)->where('transport_type', $mode)->whereNull('variant')->exists()) continue;

                    DB::table('ops_checklist_versions')->insert([
                        'company_id' => $company->id,
                        'version' => ++$version,
                        'transport_type' => $mode,
                        'variant' => null,
                        'items' => json_encode($plans->defaultTemplate($mode), JSON_THROW_ON_ERROR),
                        'created_by' => $company->owner_user_id,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            });
        }
    }
}
