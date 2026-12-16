<?php

namespace Tests\Feature\Mileage;

use App\Actions\Mileage\EnterRunMileage;
use App\Models\MileageCorrection;
use App\Models\MileageEntry;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

/**
 * A8: A Supervisor's correction to a mileage entry keeps the original value,
 * the user, the time, and the reason. See decision 0011.
 */
class CorrectRunMileageTest extends TestCase
{
    use RefreshDatabase;

    private User $crew;

    protected function setUp(): void
    {
        parent::setUp();

        $this->crew = User::factory()->create(['name' => 'Jordan Alvarez']);
    }

    private function logRun(Unit $unit, int $start, int $end, string $runNumber = '1041', ?string $date = null): MileageEntry
    {
        return app(EnterRunMileage::class)->handle($this->crew, $unit, [
            'run_date' => $date ?? now()->toDateString(),
            'run_number' => $runNumber,
            'start_odometer' => $start,
            'end_odometer' => $end,
        ], [$this->crew->id], confirmed: true);
    }

    /**
     * The correction form as it's filled in: the entry's current values,
     * with some changed, and a reason.
     *
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function correction(MileageEntry $entry, array $changes = []): array
    {
        return [
            'unit_id' => $entry->unit_id,
            'run_date' => $entry->run_date->toDateString(),
            'run_number' => $entry->run_number,
            'start_odometer' => $entry->start_odometer,
            'end_odometer' => $entry->end_odometer,
            'crew' => $entry->crew()->pluck('users.id')->all(),
            'seen_corrections' => $entry->corrections()->count(),
            'reason' => 'End reading typed wrong, checked against the dashboard',
            ...$changes,
        ];
    }

    public function test_a8_supervisor_sees_the_form_with_the_current_values(): void
    {
        $unit = Unit::factory()->create(['name' => 'Medic 1']);
        $entry = $this->logRun($unit, 48210, 48236);

        $this->actingAs(User::factory()->supervisor()->create())->get("/mileage/{$entry->id}")
            ->assertSee('Correct this entry');

        $this->actingAs(User::factory()->supervisor()->create())->get("/mileage/{$entry->id}/correct")
            ->assertOk()
            ->assertSee('value="48236"', false)
            ->assertSee('value="1041"', false)
            ->assertSee('Reason for the correction')
            ->assertSee("Don't include patient information.", false);
    }

    public function test_a8_correction_keeps_the_original_value_who_when_and_why(): void
    {
        $this->travelTo(now()->setTime(9, 15));
        $supervisor = User::factory()->supervisor()->create(['name' => 'Sam Ortiz']);
        $unit = Unit::factory()->create(['name' => 'Medic 1']);
        $entry = $this->logRun($unit, 48210, 48200);
        $this->assertSame(['end_below_start'], $entry->warnings);

        $this->travelTo(now()->addDay()->setTime(8, 0));

        $this->actingAs($supervisor)->post("/mileage/{$entry->id}/correct", $this->correction($entry, ['end_odometer' => 48250]))
            ->assertRedirect("/mileage/{$entry->id}")
            ->assertSessionHas('status', 'Correction saved. Medic 1, run 1041: 40 miles.');

        // The entry has the corrected value, and the warning is gone.
        $entry->refresh();
        $this->assertSame(48250, $entry->end_odometer);
        $this->assertSame(40, $entry->miles());
        $this->assertFalse($entry->hasWarnings());
        // Who entered it doesn't change.
        $this->assertTrue($entry->user->is($this->crew));

        // The correction keeps the original value, who, when, and why.
        $correction = MileageCorrection::sole();
        $this->assertTrue($correction->user->is($supervisor));
        $this->assertTrue($correction->created_at->equalTo(now()));
        $this->assertSame('End reading typed wrong, checked against the dashboard', $correction->reason);
        // Compared without key order: the database stores them in its own order.
        $this->assertEquals([
            'end_odometer' => ['from' => 48200, 'to' => 48250],
            'warnings' => ['from' => ['end_below_start'], 'to' => []],
        ], $correction->field_changes);

        $this->assertDatabaseHas('audit_log', [
            'user_id' => $supervisor->id,
            'action' => 'Corrected run mileage',
            'subject_id' => $entry->id,
        ]);

        $this->actingAs($supervisor)->get("/mileage/{$entry->id}")
            ->assertSee('Corrected')
            ->assertSee('Corrected by Sam Ortiz')
            ->assertSee('End reading typed wrong, checked against the dashboard')
            ->assertSee('End odometer: 48,200 → 48,250')
            ->assertSee('Warnings: End below start → None');
    }

    public function test_a8_crew_can_see_corrections_but_not_make_them(): void
    {
        $entry = $this->logRun(Unit::factory()->create(), 100, 90);

        $this->actingAs($this->crew)->get("/mileage/{$entry->id}")
            ->assertOk()
            ->assertDontSee('Correct this entry');
        $this->actingAs($this->crew)->get("/mileage/{$entry->id}/correct")->assertForbidden();
        $this->actingAs($this->crew)->post("/mileage/{$entry->id}/correct", $this->correction($entry, ['end_odometer' => 110]))
            ->assertForbidden();

        $this->assertSame(90, $entry->refresh()->end_odometer);
        $this->assertSame(0, MileageCorrection::count());
    }

    public function test_a8_administrators_can_correct_too(): void
    {
        $entry = $this->logRun(Unit::factory()->create(), 100, 90);

        $this->actingAs(User::factory()->administrator()->create())
            ->post("/mileage/{$entry->id}/correct", $this->correction($entry, ['end_odometer' => 110]))
            ->assertSessionHasNoErrors();

        $this->assertSame(110, $entry->refresh()->end_odometer);
    }

    public function test_a8_a_reason_is_required_and_something_must_change(): void
    {
        $supervisor = User::factory()->supervisor()->create();
        $entry = $this->logRun(Unit::factory()->create(), 100, 120);

        $this->actingAs($supervisor)->post("/mileage/{$entry->id}/correct", $this->correction($entry, ['end_odometer' => 125, 'reason' => '']))
            ->assertSessionHasErrors(['reason' => 'Say why the entry is being corrected, such as "End reading typed wrong, checked against the dashboard".']);

        $this->actingAs($supervisor)->post("/mileage/{$entry->id}/correct", $this->correction($entry))
            ->assertSessionHasErrors(['correction' => 'Nothing was changed. Change the values that are wrong, or go back to the entry.']);

        $this->assertSame(120, $entry->refresh()->end_odometer);
        $this->assertSame(0, MileageCorrection::count());
    }

    public function test_a8_readings_that_still_do_not_add_up_ask_the_supervisor_to_confirm(): void
    {
        $supervisor = User::factory()->supervisor()->create();
        $unit = Unit::factory()->create();
        $entry = $this->logRun($unit, 100, 120, 'R-1');
        $later = $this->logRun($unit, 120, 150, 'R-2');

        // An end reading below the start, on purpose.
        $form = $this->correction($later, ['end_odometer' => 110]);

        $this->actingAs($supervisor)->from("/mileage/{$later->id}/correct")->post("/mileage/{$later->id}/correct", $form)
            ->assertSessionHasErrors(['readings' => 'The end reading is lower than the start reading.']);
        $this->assertSame(150, $later->refresh()->end_odometer);

        $this->actingAs($supervisor)->from("/mileage/{$later->id}/correct")->followingRedirects()->post("/mileage/{$later->id}/correct", $form)
            ->assertSee('Check the odometer readings.')
            ->assertSee('Save the correction with the warning.');

        $this->actingAs($supervisor)->post("/mileage/{$later->id}/correct", [...$form, 'confirm_readings' => '1'])
            ->assertSessionHasNoErrors();

        $this->assertSame(['end_below_start'], $later->refresh()->warnings);
        $this->assertSame(-10, $later->miles());
        $this->assertFalse($entry->refresh()->hasWarnings());
    }

    public function test_a8_correcting_an_end_reading_checks_the_units_next_entry_again(): void
    {
        $supervisor = User::factory()->supervisor()->create();
        $unit = Unit::factory()->create();
        // The first run's end was typed as 48,300 instead of 48,236. The next
        // crew started from the real reading, so their entry got a warning.
        $first = $this->logRun($unit, 48210, 48300, 'R-1');
        $next = $this->logRun($unit, 48236, 48260, 'R-2');
        $this->assertSame(['start_mismatch'], $next->warnings);
        $this->assertSame(48300, $next->previous_end_odometer);

        $this->actingAs($supervisor)->post("/mileage/{$first->id}/correct", $this->correction($first, ['end_odometer' => 48236]))
            ->assertSessionHasNoErrors();

        $next->refresh();
        $this->assertFalse($next->hasWarnings());
        $this->assertSame(48236, $next->previous_end_odometer);
        // The next entry's own readings don't change, and it isn't marked corrected.
        $this->assertSame(48236, $next->start_odometer);
        $this->assertFalse($next->isCorrected());

        $this->assertDatabaseHas('audit_log', [
            'action' => 'Rechecked run mileage warnings',
            'subject_id' => $next->id,
        ]);

        $this->assertSame(0, MileageEntry::withWarnings()->count());
    }

    public function test_a8_moving_an_entry_to_another_unit_checks_both_units(): void
    {
        $supervisor = User::factory()->supervisor()->create();
        $medic1 = Unit::factory()->create(['name' => 'Medic 1']);
        $medic2 = Unit::factory()->create(['name' => 'Medic 2']);
        $this->logRun($medic1, 1000, 1010, 'M1-A');
        // Logged on Medic 1 by mistake: it was Medic 2's run.
        $wrongUnit = $this->logRun($medic1, 5000, 5020, 'M2-B');
        $medic1Next = $this->logRun($medic1, 1010, 1030, 'M1-C');
        $this->assertSame(['start_mismatch'], $wrongUnit->warnings);
        $this->assertSame(['start_mismatch'], $medic1Next->warnings);

        $this->actingAs($supervisor)->post("/mileage/{$wrongUnit->id}/correct", $this->correction($wrongUnit, [
            'unit_id' => $medic2->id,
            'reason' => 'Wrong unit picked',
        ]))->assertSessionHasNoErrors();

        $wrongUnit->refresh();
        $this->assertTrue($wrongUnit->unit->is($medic2));
        $this->assertFalse($wrongUnit->hasWarnings());
        $this->assertNull($wrongUnit->previous_end_odometer);
        $this->assertFalse($medic1Next->refresh()->hasWarnings());

        $this->actingAs($supervisor)->get("/mileage/{$wrongUnit->id}")
            ->assertSee('Unit: Medic 1 → Medic 2');
    }

    public function test_a8_crew_can_be_corrected(): void
    {
        $supervisor = User::factory()->supervisor()->create();
        $partner = User::factory()->create(['name' => 'Casey Brooks']);
        $entry = $this->logRun(Unit::factory()->create(), 100, 120);

        $this->actingAs($supervisor)->post("/mileage/{$entry->id}/correct", $this->correction($entry, [
            'crew' => [$this->crew->id, $partner->id],
            'reason' => 'Partner left off',
        ]))->assertSessionHasNoErrors();

        $this->assertEqualsCanonicalizing([$this->crew->id, $partner->id], $entry->crew()->pluck('users.id')->all());
        $this->actingAs($supervisor)->get("/mileage/{$entry->id}")
            ->assertSee('Crew: Jordan Alvarez → Casey Brooks, Jordan Alvarez');
    }

    public function test_a8_a_second_correction_keeps_the_first(): void
    {
        $first = User::factory()->supervisor()->create(['name' => 'Sam Ortiz']);
        $second = User::factory()->supervisor()->create(['name' => 'Riley Chen']);
        $entry = $this->logRun(Unit::factory()->create(), 100, 120, '77');

        $this->actingAs($first)->post("/mileage/{$entry->id}/correct", $this->correction($entry, ['end_odometer' => 125, 'reason' => 'First fix']))
            ->assertSessionHasNoErrors();
        $entry->refresh();
        $this->actingAs($second)->post("/mileage/{$entry->id}/correct", $this->correction($entry, ['end_odometer' => 124, 'reason' => 'Second fix']))
            ->assertSessionHasNoErrors();

        $corrections = $entry->refresh()->corrections;
        $this->assertCount(2, $corrections);
        // The first correction still shows what the crew entered.
        $this->assertEquals(['from' => 120, 'to' => 125], $corrections[0]->field_changes['end_odometer']);
        $this->assertEquals(['from' => 125, 'to' => 124], $corrections[1]->field_changes['end_odometer']);
        $this->assertSame(124, $entry->end_odometer);
    }

    public function test_a8_a_correction_made_while_another_supervisor_had_the_form_open_is_not_overwritten(): void
    {
        $first = User::factory()->supervisor()->create(['name' => 'Sam Ortiz']);
        $second = User::factory()->supervisor()->create();
        $entry = $this->logRun(Unit::factory()->create(), 100, 120);
        // Both open the form before either saves.
        $secondForm = $this->correction($entry, ['end_odometer' => 130, 'reason' => 'Late fix']);

        $this->actingAs($first)->post("/mileage/{$entry->id}/correct", $this->correction($entry, ['end_odometer' => 125]))
            ->assertSessionHasNoErrors();

        $this->actingAs($second)->post("/mileage/{$entry->id}/correct", $secondForm)
            ->assertSessionHasErrors(['correction' => 'Sam Ortiz corrected this entry while you had it open. Open it again to see the new values.']);

        $this->assertSame(125, $entry->refresh()->end_odometer);
        $this->assertSame(1, MileageCorrection::count());
    }

    public function test_a8_supervisors_can_list_corrected_entries(): void
    {
        $supervisor = User::factory()->supervisor()->create();
        $unit = Unit::factory()->create();
        $corrected = $this->logRun($unit, 100, 120, 'R-11');
        $this->logRun($unit, 120, 140, 'R-22');

        $this->actingAs($supervisor)->post("/mileage/{$corrected->id}/correct", $this->correction($corrected, ['run_number' => 'R-12']));

        $this->actingAs($supervisor)->get('/mileage?show=corrected')
            ->assertSee('R-12')
            ->assertDontSee('R-22');
    }

    public function test_a8_entries_change_only_by_a_correction_and_corrections_never_change(): void
    {
        $supervisor = User::factory()->supervisor()->create();
        $entry = $this->logRun(Unit::factory()->create(), 100, 120);
        $this->actingAs($supervisor)->post("/mileage/{$entry->id}/correct", $this->correction($entry, ['end_odometer' => 125]));
        $correction = MileageCorrection::sole();

        foreach ([
            fn () => $entry->refresh()->update(['end_odometer' => 1]),
            fn () => $entry->refresh()->delete(),
            fn () => $correction->update(['reason' => 'Changed']),
            fn () => $correction->delete(),
        ] as $attempt) {
            try {
                $attempt();
                $this->fail('A locked record was changed.');
            } catch (LogicException) {
            }
        }

        $this->assertSame(125, $entry->refresh()->end_odometer);
        $this->assertSame(1, MileageCorrection::count());
    }

    public function test_a8_a_past_run_can_be_moved_to_an_out_of_service_unit(): void
    {
        $supervisor = User::factory()->supervisor()->create();
        $entry = $this->logRun(Unit::factory()->create(), 100, 120);
        $retired = Unit::factory()->outOfService()->create(['name' => 'Medic 9']);

        $this->actingAs($supervisor)->get("/mileage/{$entry->id}/correct")
            ->assertSee('Medic 9 (out of service)');

        $this->actingAs($supervisor)->post("/mileage/{$entry->id}/correct", $this->correction($entry, ['unit_id' => $retired->id]))
            ->assertSessionHasNoErrors();

        $this->assertTrue($entry->refresh()->unit->is($retired));
    }
}
