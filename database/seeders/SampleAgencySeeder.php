<?php

namespace Database\Seeders;

use App\Actions\Checklists\SaveChecklist;
use App\Actions\TruckChecks\SubmitTruckCheck;
use App\Enums\Certification;
use App\Enums\ChecklistItemType;
use App\Enums\CheckResult;
use App\Enums\Role;
use App\Models\Station;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * A small, made-up agency for development: one station, three units,
 * a dozen staff across A, B, and C shifts, a truck check checklist,
 * and two submitted checks (one with a deficiency waiting for review).
 *
 * Every sample account's password is "dutyboard".
 * None of these people or numbers are real.
 */
class SampleAgencySeeder extends Seeder
{
    public const PASSWORD = 'dutyboard';

    public function run(): void
    {
        $station = Station::create(['name' => 'Station 1']);

        $medic1 = Unit::create(['station_id' => $station->id, 'name' => 'Medic 1', 'description' => 'Type I ambulance, primary']);
        $medic2 = Unit::create(['station_id' => $station->id, 'name' => 'Medic 2', 'description' => 'Type III ambulance, primary']);
        Unit::create(['station_id' => $station->id, 'name' => 'Medic 3', 'description' => 'Reserve, brake work pending'])
            ->forceFill(['out_of_service_at' => now()])->save();

        // [name, username, role, certification]
        $staff = [
            ['Dana Whitfield', 'dwhitfield', Role::Administrator, Certification::Paramedic],

            // A Shift
            ['Morgan Chen', 'mchen', Role::Supervisor, Certification::Paramedic],
            ['Jordan Alvarez', 'jalvarez', Role::Crew, Certification::Paramedic],
            ['Casey Brooks', 'cbrooks', Role::Crew, Certification::Emt],
            ['Riley Davis', 'rdavis', Role::Crew, Certification::Aemt],

            // B Shift
            ['Taylor Ellis', 'tellis', Role::Supervisor, Certification::Paramedic],
            ['Avery Foster', 'afoster', Role::Crew, Certification::Emt],
            ['Sam Garza', 'sgarza', Role::Crew, Certification::Paramedic],
            ['Drew Hayes', 'dhayes', Role::Crew, Certification::Emt],

            // C Shift
            ['Jamie Iverson', 'jiverson', Role::Supervisor, Certification::Paramedic],
            ['Quinn Jones', 'qjones', Role::Crew, Certification::Aemt],
            ['Reese Kim', 'rkim', Role::Crew, Certification::Paramedic],
            ['Parker Lopez', 'plopez', Role::Crew, Certification::Emt],
        ];

        foreach ($staff as [$name, $username, $role, $certification]) {
            User::create([
                'name' => $name,
                'username' => $username,
                'password' => self::PASSWORD,
                'role' => $role,
                'certification' => $certification,
            ]);
        }

        $this->seedTruckChecks($medic1, $medic2);
    }

    /** A sample checklist, one clean check, and one check with a deficiency. */
    private function seedTruckChecks(Unit $medic1, Unit $medic2): void
    {
        $passFail = ChecklistItemType::PassFail->value;
        $number = ChecklistItemType::Number->value;

        $rows = [
            ['section' => 'Exterior and fluids', 'label' => 'Emergency lights and siren', 'type' => $passFail],
            ['section' => 'Exterior and fluids', 'label' => 'Tires and body damage', 'type' => $passFail],
            ['section' => 'Exterior and fluids', 'label' => 'Engine oil and coolant', 'type' => $passFail],
            ['section' => 'Exterior and fluids', 'label' => 'Mileage', 'type' => $number],
            ['section' => 'Oxygen', 'label' => 'Main tank pressure (psi)', 'type' => $number],
            ['section' => 'Oxygen', 'label' => 'Portable tanks full', 'type' => $passFail],
            ['section' => 'Patient compartment', 'label' => 'Stretcher and straps', 'type' => $passFail],
            ['section' => 'Patient compartment', 'label' => 'Suction', 'type' => $passFail],
            ['section' => 'Patient compartment', 'label' => 'Monitor battery and pads', 'type' => $passFail],
        ];

        $admin = User::where('username', 'dwhitfield')->firstOrFail();
        $version = app(SaveChecklist::class)->handle($admin, $rows);

        $allPass = fn (array $overrides = []) => array_replace(
            array_map(fn (array $item) => $item['type'] === ChecklistItemType::PassFail
                ? ['result' => CheckResult::Pass->value]
                : ['value' => '0'], $version->items()),
            $overrides,
        );

        $submit = app(SubmitTruckCheck::class);

        $submit->handle(User::where('username', 'jalvarez')->firstOrFail(), $medic1, $version, $allPass([
            3 => ['value' => '48210'],
            4 => ['value' => '1900'],
        ]));

        $submit->handle(User::where('username', 'afoster')->firstOrFail(), $medic2, $version, $allPass([
            0 => ['result' => CheckResult::Fail->value, 'note' => 'Left rear warning light is out.'],
            3 => ['value' => '61877'],
            4 => ['value' => '2000'],
        ]));
    }
}
