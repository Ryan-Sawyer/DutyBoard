<?php

namespace Tests\Feature\TruckChecks;

use App\Models\TruckCheck;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A6: A Supervisor can see a list of checks with deficiencies, mark a
 * deficiency reviewed with a note, and view check history by unit and date.
 */
class ReviewDeficienciesTest extends TestCase
{
    use CreatesChecklist;
    use RefreshDatabase;

    public function test_a6_supervisor_sees_checks_waiting_for_review(): void
    {
        $version = $this->createChecklist();
        $waiting = $this->checkWithDeficiency(Unit::factory()->create(['name' => 'Medic 1']), $version);
        $this->submitCheck(Unit::factory()->create(['name' => 'Medic 2']), $version);

        $this->actingAs(User::factory()->supervisor()->create())->get('/truck-checks')
            ->assertOk()
            ->assertSee('1 check has deficiencies waiting for review.')
            ->assertSee("/truck-checks/{$waiting->id}")
            ->assertSee('1 open')
            ->assertDontSee('No issues');

        $this->actingAs(User::factory()->supervisor()->create())->get('/dashboard')
            ->assertOk()->assertSee('1 check has deficiencies to review');
    }

    public function test_a6_supervisor_can_mark_a_check_reviewed_with_a_note(): void
    {
        $supervisor = User::factory()->supervisor()->create();
        $check = $this->checkWithDeficiency();

        $this->actingAs($supervisor)->get("/truck-checks/{$check->id}")
            ->assertOk()->assertSee('Front left tire is low.')->assertSee('Mark reviewed');

        $this->actingAs($supervisor)->post("/truck-checks/{$check->id}/review", [
            'review_note' => 'Tire filled to spec, unit cleared.',
        ])->assertRedirect("/truck-checks/{$check->id}")->assertSessionHasNoErrors();

        $check->refresh();
        $this->assertTrue($check->isReviewed());
        $this->assertTrue($check->reviewer->is($supervisor));
        $this->assertSame('Tire filled to spec, unit cleared.', $check->review_note);
        $this->assertFalse($check->needsReview());

        $this->assertDatabaseHas('audit_log', [
            'user_id' => $supervisor->id,
            'action' => 'Reviewed truck check',
            'subject_id' => $check->id,
        ]);

        $this->actingAs($supervisor)->get('/truck-checks')->assertSee('Nothing waiting for review.');
        $this->actingAs($supervisor)->get("/truck-checks/{$check->id}")
            ->assertSee("Reviewed by {$supervisor->name}")->assertDontSee('Mark reviewed');
    }

    public function test_a6_a_review_needs_a_note(): void
    {
        $check = $this->checkWithDeficiency();

        $this->actingAs(User::factory()->supervisor()->create())
            ->post("/truck-checks/{$check->id}/review", ['review_note' => ' '])
            ->assertSessionHasErrors('review_note');

        $this->assertFalse($check->fresh()->isReviewed());
    }

    public function test_a6_a_check_is_reviewed_once(): void
    {
        $first = User::factory()->supervisor()->create();
        $check = $this->checkWithDeficiency();

        $this->actingAs($first)->post("/truck-checks/{$check->id}/review", ['review_note' => 'Fixed.']);

        $this->actingAs(User::factory()->supervisor()->create())
            ->post("/truck-checks/{$check->id}/review", ['review_note' => 'Also fixed.'])
            ->assertSessionHasErrors(['review_note' => "This check was already reviewed by {$first->name}."]);

        $this->assertSame('Fixed.', $check->fresh()->review_note);
    }

    public function test_a6_a_check_without_deficiencies_cannot_be_reviewed(): void
    {
        $check = $this->submitCheck(Unit::factory()->create(), $this->createChecklist());

        $this->actingAs(User::factory()->supervisor()->create())
            ->post("/truck-checks/{$check->id}/review", ['review_note' => 'Looks fine.'])
            ->assertSessionHasErrors('review_note');

        $this->assertFalse($check->fresh()->isReviewed());
    }

    public function test_a6_crew_members_cannot_review(): void
    {
        $crew = User::factory()->create();
        $check = $this->checkWithDeficiency();

        $this->actingAs($crew)->post("/truck-checks/{$check->id}/review", ['review_note' => 'Fixed it myself.'])
            ->assertForbidden();

        $this->assertFalse($check->fresh()->isReviewed());
    }

    public function test_a6_history_can_be_filtered_by_unit_and_date(): void
    {
        $supervisor = User::factory()->supervisor()->create();
        $version = $this->createChecklist();
        $medic1 = Unit::factory()->create(['name' => 'Medic 1']);
        $medic2 = Unit::factory()->create(['name' => 'Medic 2']);

        $this->travelTo('2026-11-02 08:00');
        $november = $this->submitCheck($medic1, $version);
        $this->travelTo('2026-12-01 08:00');
        $december = $this->submitCheck($medic1, $version);
        $otherUnit = $this->submitCheck($medic2, $version);

        $this->actingAs($supervisor)->get("/truck-checks?status=all&unit={$medic1->id}&from=2026-12-01&to=2026-12-31")
            ->assertOk()
            ->assertSee("/truck-checks/{$december->id}\"", false)
            ->assertDontSee("/truck-checks/{$november->id}\"", false)
            ->assertDontSee("/truck-checks/{$otherUnit->id}\"", false);

        $this->actingAs($supervisor)->get('/truck-checks?status=all')
            ->assertSee("/truck-checks/{$november->id}\"", false)
            ->assertSee("/truck-checks/{$otherUnit->id}\"", false);

        $this->actingAs($supervisor)->get('/truck-checks?from=not-a-date')->assertSessionHasErrors('from');
    }

    public function test_a6_history_includes_reviewed_checks(): void
    {
        $supervisor = User::factory()->supervisor()->create();
        $check = $this->checkWithDeficiency();
        $this->actingAs($supervisor)->post("/truck-checks/{$check->id}/review", ['review_note' => 'Fixed.']);

        $this->actingAs($supervisor)->get('/truck-checks?status=deficiencies')
            ->assertSee("/truck-checks/{$check->id}\"", false)
            ->assertSee('Reviewed');

        $this->assertSame(1, TruckCheck::withDeficiencies()->count());
        $this->assertSame(0, TruckCheck::needingReview()->count());
    }
}
