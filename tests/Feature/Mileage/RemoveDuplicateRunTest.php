<?php

namespace Tests\Feature\Mileage;

use App\Actions\Mileage\EnterRunMileage;
use App\Actions\Mileage\RemoveDuplicateRun;
use App\Models\MileageCorrection;
use App\Models\MileageEntry;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use LogicException;
use Tests\TestCase;

/**
 * An administrator removes a run that was logged twice. The row stays with
 * its values cleared, and records who removed it, when, and why. See
 * decision 0012.
 */
class RemoveDuplicateRunTest extends TestCase
{
    use RefreshDatabase;

    private User $crew;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->crew = User::factory()->create(['name' => 'Jordan Alvarez']);
        $this->admin = User::factory()->administrator()->create(['name' => 'Casey Reed', 'username' => 'creed']);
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

    private function remove(MileageEntry $entry, string $reason = 'Same run entered twice, keeping the first one'): TestResponse
    {
        return $this->actingAs($this->admin)->post("/mileage/{$entry->id}/remove", ['reason' => $reason]);
    }

    public function test_administrator_sees_the_remove_button_and_form(): void
    {
        $entry = $this->logRun(Unit::factory()->create(['name' => 'Medic 1']), 48210, 48236);

        $this->actingAs($this->admin)->get("/mileage/{$entry->id}")
            ->assertSee('Remove as duplicate');

        $this->actingAs($this->admin)->get("/mileage/{$entry->id}/remove")
            ->assertOk()
            ->assertSee('Remove duplicate run')
            ->assertSee('48,210 → 48,236')
            ->assertSee('Why is this run a duplicate?')
            ->assertSee("Don't include patient information.", false);
    }

    public function test_only_administrators_can_remove_a_run(): void
    {
        $entry = $this->logRun(Unit::factory()->create(), 100, 120);
        $supervisor = User::factory()->supervisor()->create();

        foreach ([$supervisor, $this->crew] as $person) {
            $this->actingAs($person)->get("/mileage/{$entry->id}")
                ->assertOk()
                ->assertDontSee('Remove as duplicate');
            $this->actingAs($person)->get("/mileage/{$entry->id}/remove")->assertForbidden();
            $this->actingAs($person)->post("/mileage/{$entry->id}/remove", ['reason' => 'Duplicate'])->assertForbidden();
        }

        $this->assertFalse($entry->refresh()->isRemoved());
    }

    public function test_removing_a_duplicate_clears_its_values_and_keeps_the_row_with_who_when_and_why(): void
    {
        $this->travelTo(now()->setTime(9, 15));
        $unit = Unit::factory()->create(['name' => 'Medic 1']);
        $this->logRun($unit, 48210, 48236, '1041');
        $duplicate = $this->logRun($unit, 48210, 48236, '1041');
        $this->assertSame(['start_mismatch'], $duplicate->warnings);

        $this->travelTo(now()->setTime(10, 30));

        $this->remove($duplicate)
            ->assertRedirect("/mileage/{$duplicate->id}")
            ->assertSessionHas('status', 'Duplicate removed. Medic 1, run 1041 no longer counts in mileage. Its row stays, with who removed it.');

        // The row stays, with its run values null.
        $duplicate->refresh();
        $this->assertNull($duplicate->run_number);
        $this->assertNull($duplicate->start_odometer);
        $this->assertNull($duplicate->end_odometer);
        $this->assertNull($duplicate->previous_end_odometer);
        $this->assertNull($duplicate->warnings);
        $this->assertNull($duplicate->miles());
        $this->assertCount(0, $duplicate->crew);
        // What identifies it stays: the unit, the date, and who entered it.
        $this->assertSame($unit->id, $duplicate->unit_id);
        $this->assertSame($this->crew->id, $duplicate->user_id);

        $this->assertTrue($duplicate->isRemoved());
        $this->assertSame($this->admin->id, $duplicate->removed_by_id);
        $this->assertSame('10:30', $duplicate->removed_at->format('H:i'));
        $this->assertSame('Same run entered twice, keeping the first one', $duplicate->removal_reason);

        // The values it held stay in its history.
        $record = MileageCorrection::sole();
        $this->assertTrue($record->removes_duplicate);
        $this->assertSame($this->admin->id, $record->user_id);
        $this->assertEquals([
            'run_number' => ['from' => '1041', 'to' => null],
            'start_odometer' => ['from' => 48210, 'to' => null],
            'end_odometer' => ['from' => 48236, 'to' => null],
            'crew' => ['from' => [$this->crew->id], 'to' => []],
            'warnings' => ['from' => ['start_mismatch'], 'to' => []],
        ], $record->field_changes);

        $this->assertDatabaseHas('audit_log', [
            'user_id' => $this->admin->id,
            'action' => 'Removed duplicate run mileage',
            'subject_id' => $duplicate->id,
        ]);

        $this->actingAs(User::factory()->supervisor()->create())->get("/mileage/{$duplicate->id}")
            ->assertOk()
            ->assertSee('Medic 1 · duplicate run')
            ->assertSee('Duplicate removed by Casey Reed (&#64;creed)', false)
            ->assertSee('Same run entered twice, keeping the first one')
            ->assertSee('Removed as a duplicate by Casey Reed')
            ->assertSee('End odometer: 48,236 → cleared')
            ->assertSee('Crew: Jordan Alvarez → Nobody')
            ->assertDontSee('Correct this entry')
            ->assertDontSee('Remove as duplicate');
    }

    public function test_a_reason_is_required(): void
    {
        $entry = $this->logRun(Unit::factory()->create(), 100, 120);

        $this->remove($entry, '')->assertSessionHasErrors('reason');

        $this->assertFalse($entry->refresh()->isRemoved());
    }

    public function test_removed_runs_drop_out_of_the_list_and_have_their_own_tab(): void
    {
        $unit = Unit::factory()->create();
        $this->logRun($unit, 100, 120, 'R-11');
        $duplicate = $this->logRun($unit, 100, 120, 'R-22');
        $this->remove($duplicate);
        $supervisor = User::factory()->supervisor()->create();

        foreach (['all', 'warnings', 'corrected'] as $showing) {
            $this->actingAs($supervisor)->get("/mileage?show={$showing}")
                ->assertOk()
                ->assertDontSee("/mileage/{$duplicate->id}\"", false);
        }

        $this->actingAs($supervisor)->get('/mileage?show=removed')
            ->assertOk()
            ->assertSee("/mileage/{$duplicate->id}\"", false)
            ->assertSee('Duplicate removed')
            ->assertDontSee('R-11');
    }

    public function test_the_units_odometer_and_next_entry_skip_the_removed_run(): void
    {
        $unit = Unit::factory()->create(['name' => 'Medic 1']);
        $this->logRun($unit, 100, 150, 'R-1');
        // The same run entered again, with the end typed wrong.
        $duplicate = $this->logRun($unit, 100, 160, 'R-1');

        $this->remove($duplicate);

        $this->assertSame(150, $unit->fresh()->latestMileageEntry->end_odometer);
        $this->actingAs($this->admin)->get('/')->assertSee('odometer 150');

        // The next run is checked against the run before the duplicate.
        $next = $this->logRun($unit, 150, 170, 'R-2');
        $this->assertFalse($next->hasWarnings());
        $this->assertSame(150, $next->previous_end_odometer);
    }

    public function test_removing_a_duplicate_checks_the_units_next_entry_again(): void
    {
        $unit = Unit::factory()->create();
        $this->logRun($unit, 100, 150, 'R-1');
        $duplicate = $this->logRun($unit, 100, 160, 'R-1');
        // The next crew started from the duplicate's wrong end reading.
        $next = $this->logRun($unit, 160, 180, 'R-2');
        $this->assertFalse($next->hasWarnings());

        $this->remove($duplicate);

        // Without the duplicate, its start doesn't match the run before it.
        $next->refresh();
        $this->assertSame(['start_mismatch'], $next->warnings);
        $this->assertSame(150, $next->previous_end_odometer);
        $this->assertSame(160, $next->start_odometer);
        $this->assertFalse($next->isCorrected());

        $this->assertDatabaseHas('audit_log', [
            'action' => 'Rechecked run mileage warnings',
            'subject_id' => $next->id,
        ]);
    }

    public function test_a_removed_run_cannot_be_corrected_or_removed_again(): void
    {
        $entry = $this->logRun(Unit::factory()->create(), 100, 120);
        $this->remove($entry);
        $supervisor = User::factory()->supervisor()->create();

        $this->actingAs($supervisor)->get("/mileage/{$entry->id}/correct")->assertForbidden();
        $this->actingAs($this->admin)->get("/mileage/{$entry->id}/remove")->assertForbidden();
        $this->remove($entry, 'Again')->assertForbidden();

        $this->assertSame(1, MileageCorrection::count());
    }

    public function test_two_administrators_removing_the_same_run_record_only_the_first(): void
    {
        $entry = $this->logRun(Unit::factory()->create(), 100, 120);
        $other = User::factory()->administrator()->create();
        $stale = MileageEntry::find($entry->id);

        app(RemoveDuplicateRun::class)->handle($this->admin, $entry, 'Entered twice');

        try {
            app(RemoveDuplicateRun::class)->handle($other, $stale, 'Also entered twice');
            $this->fail('A removed run was removed again.');
        } catch (ValidationException $exception) {
            $this->assertSame(['Casey Reed already removed this run as a duplicate.'], $exception->errors()['removal']);
        }

        $this->assertSame($this->admin->id, $entry->refresh()->removed_by_id);
        $this->assertSame(1, MileageCorrection::count());
    }

    public function test_a_removed_run_still_cannot_be_deleted(): void
    {
        $entry = $this->logRun(Unit::factory()->create(), 100, 120);
        $this->remove($entry);

        $this->expectException(LogicException::class);
        $entry->refresh()->delete();
    }
}
