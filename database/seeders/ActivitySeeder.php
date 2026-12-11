<?php

namespace Database\Seeders;

use App\Enums\Billability;
use App\Models\Activity;
use Illuminate\Database\Seeder;

class ActivitySeeder extends Seeder
{
    /**
     * Activities that are always non-billable. Everything else is set per project.
     *
     * @var list<string>
     */
    private const NON_BILLABLE = ['Bench', 'Investment', 'Presales', 'Pro Bono', 'Vacation'];

    /**
     * The starting catalogue. Legal Holiday is created by the migration.
     *
     * @var list<string>
     */
    private const DEFAULTS = [
        'Bench',
        'Business Development',
        'Communications',
        'Development',
        'Design',
        'Estimations',
        'Interviews/Recruitment',
        'Investment',
        'Onboarding',
        'Operations/Reporting',
        'Presales',
        'Project Management',
        'Pro Bono',
        'Testing (QA)',
        'Vacation',
    ];

    /**
     * Add the starting activities that are missing, leaving existing ones untouched.
     */
    public function run(): void
    {
        foreach (self::DEFAULTS as $name) {
            Activity::firstOrCreate(['name' => $name], [
                'default_billability' => in_array($name, self::NON_BILLABLE, true)
                    ? Billability::NonBillable
                    : Billability::Configurable,
            ]);
        }
    }
}
