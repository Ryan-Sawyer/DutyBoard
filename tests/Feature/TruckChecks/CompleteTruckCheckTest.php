<?php

namespace Tests\Feature\TruckChecks;

use App\Models\TruckCheck;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

/**
 * A5: A Crew member can complete and submit a truck check from a phone
 * browser. A Fail requires a note. The submission records the date, time,
 * unit, and user, and cannot be edited after submission.
 */
class CompleteTruckCheckTest extends TestCase
{
    use CreatesChecklist;
    use RefreshDatabase;

    public function test_a5_crew_member_sees_the_checklist_and_in_service_units(): void
    {
        $this->createChecklist();
        Unit::factory()->create(['name' => 'Medic 1']);
        Unit::factory()->outOfService()->create(['name' => 'Medic 9']);

        $this->actingAs(User::factory()->create())->get('/truck-checks/create')
            ->assertOk()
            ->assertSee('Medic 1')
            ->assertDontSee('Medic 9')
            ->assertSee('Exterior')
            ->assertSee('Main O2 psi')
            ->assertSee('Submit check');
    }

    public function test_a5_crew_member_can_submit_a_check(): void
    {
        $this->travelTo(now()->setTime(7, 15));
        $crew = User::factory()->create();
        $unit = Unit::factory()->create();
        $version = $this->createChecklist();

        $response = $this->actingAs($crew)->post('/truck-checks', [
            'unit_id' => $unit->id,
            'checklist_template_version_id' => $version->id,
            'answers' => $this->passingAnswers([0 => ['result' => 'na', 'note' => 'Bulbs on order']]),
        ]);

        $check = TruckCheck::sole();
        $response->assertRedirect("/truck-checks/{$check->id}")
            ->assertSessionHas('status', 'Check submitted. No deficiencies.');

        $this->assertTrue($check->unit->is($unit));
        $this->assertTrue($check->user->is($crew));
        $this->assertTrue($check->submitted_at->equalTo(now()));
        $this->assertSame(0, $check->deficiency_count);
        $this->assertSame($version->id, $check->checklist_template_version_id);

        $this->assertSame(
            ['N/A', 'Pass', '2000', 'A1234'],
            $check->answers->map->displayAnswer()->all(),
        );
        $this->assertSame('Bulbs on order', $check->answers[0]->note);

        $this->assertDatabaseHas('audit_log', [
            'user_id' => $crew->id,
            'action' => 'Submitted truck check',
            'subject_id' => $check->id,
        ]);

        $this->actingAs($crew)->get("/truck-checks/{$check->id}")->assertOk()->assertSee('No issues');
    }

    public function test_a5_a_fail_without_a_note_cannot_be_submitted(): void
    {
        $unit = Unit::factory()->create();
        $version = $this->createChecklist();

        $this->actingAs(User::factory()->create())->post('/truck-checks', [
            'unit_id' => $unit->id,
            'checklist_template_version_id' => $version->id,
            'answers' => $this->passingAnswers([1 => ['result' => 'fail', 'note' => '  ']]),
        ])->assertSessionHasErrors(['answers.1.note' => 'A Fail needs a note so the supervisor knows what to fix.']);

        $this->assertSame(0, TruckCheck::count());
    }

    public function test_a5_a_fail_with_a_note_is_a_deficiency(): void
    {
        $unit = Unit::factory()->create();
        $version = $this->createChecklist();

        $this->actingAs(User::factory()->create())->post('/truck-checks', [
            'unit_id' => $unit->id,
            'checklist_template_version_id' => $version->id,
            'answers' => $this->passingAnswers([
                0 => ['result' => 'fail', 'note' => 'Light bar flickers.'],
                1 => ['result' => 'fail', 'note' => 'Tread is low.'],
            ]),
        ])->assertSessionHas('status', 'Check submitted. 2 deficiencies were sent to a supervisor for review.');

        $check = TruckCheck::sole();
        $this->assertSame(2, $check->deficiency_count);
        $this->assertTrue($check->needsReview());
    }

    public function test_a5_every_item_must_be_answered(): void
    {
        $unit = Unit::factory()->create();
        $version = $this->createChecklist();

        $this->actingAs(User::factory()->create())->post('/truck-checks', [
            'unit_id' => $unit->id,
            'checklist_template_version_id' => $version->id,
            'answers' => [0 => ['result' => 'pass'], 2 => ['value' => 'full']],
        ])->assertSessionHasErrors([
            'answers.1.result' => 'Choose Pass, Fail, or N/A.',
            'answers.2.value' => 'Enter a number.',
            'answers.3.value' => 'Enter an answer.',
        ]);

        $this->assertSame(0, TruckCheck::count());
    }

    public function test_a5_a_pass_note_is_not_kept(): void
    {
        $check = $this->submitCheck(Unit::factory()->create(), $this->createChecklist(), [
            0 => ['result' => 'pass', 'note' => 'typed before switching to Pass'],
        ]);

        $this->assertNull($check->answers[0]->note);
    }

    public function test_a5_out_of_service_units_cannot_be_checked(): void
    {
        $unit = Unit::factory()->outOfService()->create();
        $version = $this->createChecklist();

        $this->actingAs(User::factory()->create())->post('/truck-checks', [
            'unit_id' => $unit->id,
            'checklist_template_version_id' => $version->id,
            'answers' => $this->passingAnswers(),
        ])->assertSessionHasErrors('unit_id');

        $this->assertSame(0, TruckCheck::count());
    }

    public function test_a5_a_check_started_on_an_old_version_is_saved_against_that_version(): void
    {
        $unit = Unit::factory()->create();
        $old = $this->createChecklist();
        $rows = $this->checklistRows();
        $rows[] = ['section' => 'Oxygen', 'label' => 'Portable tanks full', 'type' => 'pass_fail'];
        $this->createChecklist($rows);

        $this->actingAs(User::factory()->create())->post('/truck-checks', [
            'unit_id' => $unit->id,
            'checklist_template_version_id' => $old->id,
            'answers' => $this->passingAnswers(),
        ])->assertSessionHasNoErrors();

        $check = TruckCheck::sole();
        $this->assertSame($old->id, $check->checklist_template_version_id);
        $this->assertCount(4, $check->answers);
    }

    public function test_a5_submitted_checks_cannot_be_edited_or_deleted(): void
    {
        $check = $this->checkWithDeficiency();

        try {
            $check->update(['deficiency_count' => 0]);
            $this->fail('A submitted check was changed.');
        } catch (LogicException) {
        }

        try {
            $check->answers[0]->update(['result' => 'fail']);
            $this->fail('A submitted answer was changed.');
        } catch (LogicException) {
        }

        try {
            $check->delete();
            $this->fail('A submitted check was deleted.');
        } catch (LogicException) {
        }

        $this->assertSame(1, TruckCheck::count());

        // And there's no screen for it.
        $this->actingAs(User::factory()->administrator()->create());
        $this->get("/truck-checks/{$check->id}/edit")->assertNotFound();
        $this->put("/truck-checks/{$check->id}", [])->assertStatus(405);
        $this->delete("/truck-checks/{$check->id}")->assertStatus(405);
    }

    public function test_a5_without_a_checklist_the_form_says_so(): void
    {
        Unit::factory()->create();

        $this->actingAs(User::factory()->create())->get('/truck-checks/create')
            ->assertOk()
            ->assertSee("There's no checklist yet", false)
            ->assertDontSee('Submit check');
    }

    public function test_a5_crew_members_see_their_own_checks_only(): void
    {
        $crew = User::factory()->create();
        $version = $this->createChecklist();
        $unit = Unit::factory()->create();
        $mine = $this->submitCheck($unit, $version, by: $crew);
        $theirs = $this->submitCheck($unit, $version);

        $this->actingAs($crew)->get("/truck-checks/{$mine->id}")->assertOk();
        $this->actingAs($crew)->get("/truck-checks/{$theirs->id}")->assertForbidden();
        $this->actingAs($crew)->get('/truck-checks')->assertForbidden();
    }
}
