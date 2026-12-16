<?php

namespace Tests\Feature\Mileage;

use App\Actions\Mileage\EnterRunMileage;
use App\Models\MileageEntry;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

/**
 * A7: A crew member can enter a run mileage entry. Miles are calculated,
 * and the odometer warnings appear when they should: when the end reading
 * is lower than the start, or the start doesn't match the unit's last end
 * reading. A warning asks the crew member to confirm (decision 0010).
 */
class EnterRunMileageTest extends TestCase
{
    use RefreshDatabase;

    /** @param array<string, mixed> $overrides */
    private function entry(Unit $unit, array $overrides = []): array
    {
        return [
            'unit_id' => $unit->id,
            'run_date' => now()->toDateString(),
            'run_number' => '1041',
            'start_odometer' => 48210,
            'end_odometer' => 48236,
            ...$overrides,
        ];
    }

    /** Saves an earlier run for the unit, so the next one has a last end reading. */
    private function earlierRun(Unit $unit, int $end, ?string $date = null): MileageEntry
    {
        $crew = User::factory()->create();

        return app(EnterRunMileage::class)->handle($crew, $unit, [
            'run_date' => $date ?? now()->subDay()->toDateString(),
            'run_number' => '1000',
            'start_odometer' => $end - 10,
            'end_odometer' => $end,
        ], [$crew->id], confirmed: true);
    }

    public function test_a7_crew_member_sees_the_form_with_in_service_units_and_active_people(): void
    {
        $crew = User::factory()->create(['name' => 'Jordan Alvarez']);
        User::factory()->create(['name' => 'Casey Brooks']);
        User::factory()->deactivated()->create(['name' => 'Former Medic']);
        $medic1 = Unit::factory()->create(['name' => 'Medic 1']);
        Unit::factory()->outOfService()->create(['name' => 'Medic 9']);
        $this->earlierRun($medic1, 48210);

        $this->actingAs($crew)->get('/mileage/create')
            ->assertOk()
            ->assertSee('Medic 1')
            ->assertSee('last end 48,210')
            ->assertDontSee('Medic 9')
            ->assertSee('Casey Brooks')
            ->assertDontSee('Former Medic')
            ->assertSee('Save mileage');
    }

    public function test_a7_crew_member_can_enter_mileage_and_miles_are_calculated(): void
    {
        $this->travelTo(now()->setTime(14, 30));
        $crew = User::factory()->create();
        $partner = User::factory()->create();
        $unit = Unit::factory()->create(['name' => 'Medic 1']);

        $response = $this->actingAs($crew)->post('/mileage', [
            ...$this->entry($unit),
            'crew' => [$crew->id, $partner->id],
        ]);

        $entry = MileageEntry::sole();
        $response->assertRedirect("/mileage/{$entry->id}")
            ->assertSessionHas('status', 'Mileage saved. Medic 1, run 1041: 26 miles.');

        $this->assertTrue($entry->unit->is($unit));
        $this->assertTrue($entry->user->is($crew));
        $this->assertSame(26, $entry->miles());
        $this->assertTrue($entry->entered_at->equalTo(now()));
        $this->assertFalse($entry->hasWarnings());
        $this->assertNull($entry->previous_end_odometer);
        $this->assertEqualsCanonicalizing([$crew->id, $partner->id], $entry->crew->pluck('id')->all());

        $this->assertDatabaseHas('audit_log', [
            'user_id' => $crew->id,
            'action' => 'Entered run mileage',
            'subject_id' => $entry->id,
        ]);

        $this->actingAs($crew)->get("/mileage/{$entry->id}")
            ->assertOk()
            ->assertSee('48,236')
            ->assertSee($partner->name);
    }

    public function test_a7_a_start_matching_the_last_end_reading_has_no_warning(): void
    {
        $crew = User::factory()->create();
        $unit = Unit::factory()->create();
        $this->earlierRun($unit, 48210);

        $this->actingAs($crew)->post('/mileage', [...$this->entry($unit), 'crew' => [$crew->id]])
            ->assertSessionHasNoErrors();

        $entry = MileageEntry::latest('id')->first();
        $this->assertFalse($entry->hasWarnings());
        $this->assertSame(48210, $entry->previous_end_odometer);
    }

    public function test_a7_an_end_reading_below_the_start_warns_and_is_not_saved_until_confirmed(): void
    {
        $crew = User::factory()->create();
        $unit = Unit::factory()->create();
        $readings = [...$this->entry($unit, ['end_odometer' => 48200]), 'crew' => [$crew->id]];

        $this->actingAs($crew)->from('/mileage/create')->post('/mileage', $readings)
            ->assertRedirect('/mileage/create')
            ->assertSessionHasErrors(['readings' => 'The end reading is lower than the start reading.']);
        $this->assertSame(0, MileageEntry::count());

        $this->actingAs($crew)->from('/mileage/create')->followingRedirects()->post('/mileage', $readings)
            ->assertSee('Check the odometer readings.')
            ->assertSee('The end reading is lower than the start reading.')
            ->assertSee('These readings are right.')
            ->assertSee('value="48200"', false);

        $this->actingAs($crew)->post('/mileage', [...$readings, 'confirm_readings' => '1'])
            ->assertSessionHasNoErrors();

        $entry = MileageEntry::sole();
        $this->assertSame(['end_below_start'], $entry->warnings);
        $this->assertSame(-10, $entry->miles());
    }

    public function test_a7_a_start_that_does_not_match_the_last_end_reading_warns(): void
    {
        $crew = User::factory()->create();
        $unit = Unit::factory()->create();
        $this->earlierRun($unit, 48150);

        $this->actingAs($crew)->post('/mileage', [...$this->entry($unit), 'crew' => [$crew->id]])
            ->assertSessionHasErrors(['readings' => "The start reading doesn't match the unit's last end reading of 48,150."]);

        $this->actingAs($crew)->post('/mileage', [...$this->entry($unit), 'crew' => [$crew->id], 'confirm_readings' => '1'])
            ->assertSessionHasNoErrors();

        $entry = MileageEntry::latest('id')->first();
        $this->assertSame(['start_mismatch'], $entry->warnings);
        $this->assertSame(48150, $entry->previous_end_odometer);

        $this->actingAs(User::factory()->supervisor()->create())->get("/mileage/{$entry->id}")
            ->assertSee("These readings don't add up.", false)
            ->assertSee("The start reading doesn't match the unit's last end reading of 48,150.");
    }

    public function test_a7_the_last_end_reading_is_from_the_latest_run_on_or_before_the_run_date(): void
    {
        $crew = User::factory()->create();
        $unit = Unit::factory()->create();
        $this->earlierRun($unit, 48100, now()->subDays(3)->toDateString());
        $this->earlierRun($unit, 48210, now()->subDays(2)->toDateString());
        // Entered for a later day than the run below, so it isn't compared.
        $this->earlierRun($unit, 48500, now()->toDateString());

        $this->actingAs($crew)->post('/mileage', [
            ...$this->entry($unit, ['run_date' => now()->subDay()->toDateString()]),
            'crew' => [$crew->id],
        ])->assertSessionHasNoErrors();
    }

    public function test_a7_both_warnings_can_appear_together(): void
    {
        $crew = User::factory()->create();
        $unit = Unit::factory()->create();
        $this->earlierRun($unit, 50000);

        $this->actingAs($crew)->post('/mileage', [...$this->entry($unit, ['end_odometer' => 48000]), 'crew' => [$crew->id]])
            ->assertSessionHasErrors('readings');

        $this->assertCount(2, session('errors')->get('readings'));
    }

    public function test_a7_every_field_is_required_and_checked(): void
    {
        $unit = Unit::factory()->create();

        $this->actingAs(User::factory()->create())->post('/mileage', [
            'unit_id' => $unit->id,
            'run_date' => now()->addDay()->toDateString(),
            'run_number' => '',
            'start_odometer' => '48210.5',
            'end_odometer' => '',
        ])->assertSessionHasErrors([
            'run_date' => "The run date can't be in the future.",
            'run_number' => 'Enter the run number.',
            'start_odometer' => 'Enter whole miles, with no decimals.',
            'end_odometer' => 'Enter the end odometer reading.',
            'crew' => 'Choose who was on the run.',
        ]);

        $this->assertSame(0, MileageEntry::count());
    }

    public function test_a7_deactivated_people_cannot_be_on_the_crew(): void
    {
        $crew = User::factory()->create();
        $former = User::factory()->deactivated()->create();
        $unit = Unit::factory()->create();

        $this->actingAs($crew)->post('/mileage', [...$this->entry($unit), 'crew' => [$crew->id, $former->id]])
            ->assertSessionHasErrors(['crew.1' => 'Someone chosen for the crew no longer has an active account.']);
    }

    public function test_a7_out_of_service_units_cannot_get_mileage(): void
    {
        $crew = User::factory()->create();
        $unit = Unit::factory()->outOfService()->create();

        $this->actingAs($crew)->post('/mileage', [...$this->entry($unit), 'crew' => [$crew->id]])
            ->assertSessionHasErrors(['unit_id' => "That unit is out of service, so mileage can't be entered for it."]);
    }

    public function test_a7_saved_entries_cannot_be_changed_or_deleted(): void
    {
        $entry = $this->earlierRun(Unit::factory()->create(), 48210);

        try {
            $entry->update(['end_odometer' => 1]);
            $this->fail('An entry was changed.');
        } catch (LogicException) {
        }

        $this->expectException(LogicException::class);
        $entry->delete();
    }

    public function test_a7_crew_see_entries_they_made_or_were_on_but_not_the_list(): void
    {
        $unit = Unit::factory()->create();
        $enteredBy = User::factory()->create();
        $onCrew = User::factory()->create();
        $other = User::factory()->create();

        $entry = app(EnterRunMileage::class)->handle($enteredBy, $unit, [
            'run_date' => now()->toDateString(), 'run_number' => '7', 'start_odometer' => 10, 'end_odometer' => 20,
        ], [$enteredBy->id, $onCrew->id]);

        $this->actingAs($enteredBy)->get("/mileage/{$entry->id}")->assertOk();
        $this->actingAs($onCrew)->get("/mileage/{$entry->id}")->assertOk();
        $this->actingAs($other)->get("/mileage/{$entry->id}")->assertForbidden();
        $this->actingAs($other)->get('/mileage')->assertForbidden();
    }

    public function test_a7_supervisors_see_every_entry_and_can_narrow_to_warnings(): void
    {
        $supervisor = User::factory()->supervisor()->create();
        $medic1 = Unit::factory()->create(['name' => 'Medic 1']);
        $medic2 = Unit::factory()->create(['name' => 'Medic 2']);
        $crew = User::factory()->create();
        $enter = app(EnterRunMileage::class);

        $enter->handle($crew, $medic1, ['run_date' => now()->toDateString(), 'run_number' => 'R-11', 'start_odometer' => 100, 'end_odometer' => 120], [$crew->id]);
        $enter->handle($crew, $medic2, ['run_date' => now()->toDateString(), 'run_number' => 'R-22', 'start_odometer' => 500, 'end_odometer' => 400], [$crew->id], confirmed: true);

        $this->actingAs($supervisor)->get('/mileage')
            ->assertOk()
            ->assertSee('R-11')
            ->assertSee('R-22');

        $this->actingAs($supervisor)->get('/mileage?show=warnings')
            ->assertDontSee('R-11')
            ->assertSee('R-22');

        $this->actingAs($supervisor)->get("/mileage?unit={$medic1->id}")
            ->assertSee('R-11')
            ->assertDontSee('R-22');
    }

    public function test_a7_the_dashboard_shows_each_units_odometer(): void
    {
        $unit = Unit::factory()->create(['name' => 'Medic 1']);
        $this->earlierRun($unit, 48236);

        $this->actingAs(User::factory()->create())->get('/')
            ->assertOk()
            ->assertSee('odometer 48,236')
            ->assertSee('Enter run mileage');
    }
}
