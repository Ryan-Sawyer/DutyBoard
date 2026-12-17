<?php

namespace Tests\Feature\Reports;

use App\Actions\TruckChecks\ReviewTruckCheck;
use App\Models\AuditLog;
use App\Models\ChecklistTemplateVersion;
use App\Models\TruckCheck;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Feature\TruckChecks\CreatesChecklist;
use Tests\TestCase;

/**
 * A11 (truck check part): the truck check report shows checks by unit for a
 * chosen date range, the days each unit went without a check, and
 * deficiencies, and exports to CSV. Open deficiencies are listed from any
 * date until a supervisor reviews them (A6).
 */
class TruckCheckReportTest extends TestCase
{
    use CreatesChecklist;
    use RefreshDatabase;

    private User $crew;

    private User $supervisor;

    private ChecklistTemplateVersion $version;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-16 12:00:00');
        $this->crew = User::factory()->create(['name' => 'Jordan Alvarez']);
        $this->supervisor = User::factory()->supervisor()->create(['name' => 'Sam Ortiz']);
        $this->version = $this->createChecklist();
    }

    /** Submit a check at a given time, then come back to today. */
    private function checkAt(Unit $unit, string $when, array $overrides = []): TruckCheck
    {
        $this->travelTo($when);
        $check = $this->submitCheck($unit, $this->version, $overrides, $this->crew);
        $this->travelTo('2026-12-16 12:00:00');

        return $check;
    }

    private function failingAt(Unit $unit, string $when, string $note = 'Front left tire is low.'): TruckCheck
    {
        return $this->checkAt($unit, $when, [1 => ['result' => 'fail', 'note' => $note]]);
    }

    private function review(TruckCheck $check): TruckCheck
    {
        return app(ReviewTruckCheck::class)->handle($this->supervisor, $check, 'Tire filled, unit cleared.');
    }

    /** @return list<list<string>> */
    private function csvRows(TestResponse $response): array
    {
        $content = $response->streamedContent();
        $this->assertStringStartsWith("\u{FEFF}", $content);

        $lines = array_filter(explode("\n", substr($content, strlen("\u{FEFF}"))));

        return array_values(array_map(fn (string $line) => str_getcsv($line, escape: ''), $lines));
    }

    public function test_crew_cannot_see_the_report_or_download_it(): void
    {
        $this->actingAs($this->crew)->get('/reports/truck-checks')->assertForbidden();

        foreach (['units', 'checks', 'deficiencies'] as $rows) {
            $this->actingAs($this->crew)->get("/reports/truck-checks/csv?rows={$rows}")->assertForbidden();
        }
    }

    public function test_supervisors_and_administrators_can_switch_between_reports(): void
    {
        $this->actingAs($this->supervisor)->get('/reports/mileage?from=2026-12-01&to=2026-12-15')
            ->assertOk()
            ->assertSee(route('reports.truck-checks', ['from' => '2026-12-01', 'to' => '2026-12-15']));

        $this->actingAs(User::factory()->administrator()->create())->get('/reports/truck-checks')
            ->assertOk()
            ->assertSee(route('reports.mileage', ['from' => '2026-12-01', 'to' => '2026-12-16']));
    }

    public function test_a11_shows_checks_and_days_without_a_check_by_unit_with_totals(): void
    {
        $medic1 = Unit::factory()->create(['name' => 'Medic 1']);
        $medic2 = Unit::factory()->create(['name' => 'Medic 2']);
        Unit::factory()->create(['name' => 'Medic 3']);

        // Medic 1: two checks on Dec 1 count as one day, plus Dec 3. One check has a Fail.
        $this->checkAt($medic1, '2026-12-01 07:00:00');
        $this->checkAt($medic1, '2026-12-01 19:00:00');
        $this->failingAt($medic1, '2026-12-03 07:00:00');
        // Medic 2: one check on Dec 2, and one outside the range.
        $this->checkAt($medic2, '2026-12-02 07:00:00');
        $this->checkAt($medic2, '2026-11-30 07:00:00');

        $response = $this->actingAs($this->supervisor)->get('/reports/truck-checks?from=2026-12-01&to=2026-12-05')->assertOk();

        $response->assertSeeInOrder(['Dec 1, 2026 to Dec 5, 2026', 'All units']);
        $response->assertSee('5 days counted, up to Dec 5.');
        $response->assertSeeInOrder(['Medic 1', '<td>3</td>', '<td>2 of 5</td>', '<td>3</td>', 'hide-on-phone">1</td>', 'hide-on-phone">1</td>', 'Dec 3, 07:00'], false);
        $response->assertSeeInOrder(['Medic 2', '<td>1</td>', '<td>1 of 5</td>', '<td>4</td>'], false);
        // A unit in service with no checks shows every day missed, rather than going missing.
        $response->assertSeeInOrder(['Medic 3', '<td>0</td>', '<td>0 of 5</td>', '<td>5</td>', 'None in range'], false);
        $response->assertSeeInOrder(['Total', '<th>4</th>', '<th></th>', '<th>12</th>'], false);
    }

    public function test_a11_days_after_today_are_not_counted_as_missed(): void
    {
        $medic1 = Unit::factory()->create(['name' => 'Medic 1']);
        $this->checkAt($medic1, '2026-12-16 07:00:00');

        // With no dates, the report covers this month so far.
        $this->actingAs($this->supervisor)->get('/reports/truck-checks')
            ->assertOk()
            ->assertSee('Dec 1, 2026 to Dec 16, 2026')
            ->assertSeeInOrder(['Medic 1', '<td>1</td>', '<td>1 of 16</td>', '<td>15</td>'], false);

        $this->actingAs($this->supervisor)->get('/reports/truck-checks?from=2026-12-15&to=2026-12-31')
            ->assertOk()
            ->assertSee('2 days counted, up to Dec 16.')
            ->assertSeeInOrder(['Medic 1', '<td>1 of 2</td>', '<td>1</td>'], false);

        $this->actingAs($this->supervisor)->get('/reports/truck-checks?from=2027-01-01&to=2027-01-31')
            ->assertOk()
            ->assertSee("This range hasn't started yet", false)
            ->assertSeeInOrder(['Medic 1', '<td>0 of 0</td>', '<td>0</td>'], false);
    }

    public function test_a11_open_deficiencies_are_listed_from_any_date_until_reviewed(): void
    {
        $medic1 = Unit::factory()->create(['name' => 'Medic 1']);
        $medic2 = Unit::factory()->create(['name' => 'Medic 2']);

        $old = $this->failingAt($medic1, '2026-10-02 07:00:00', 'Rear door latch sticks.');
        $reviewed = $this->review($this->failingAt($medic2, '2026-12-02 07:00:00', 'Suction unit weak.'));

        $response = $this->actingAs($this->supervisor)->get('/reports/truck-checks?from=2026-12-01&to=2026-12-15')->assertOk();

        // The October Fail is outside the range but still open, so it's listed.
        $response->assertSee('Open deficiencies')
            ->assertSee('Rear door latch sticks.')
            ->assertSee(route('truck-checks.show', $old), false)
            ->assertSee('Exterior: Tires')
            ->assertDontSee('Suction unit weak.');
        // Medic 2's reviewed check counts as a check with deficiencies, but not as open.
        $response->assertSeeInOrder(['Medic 2', '<td>1</td>', '<td>1 of 15</td>', '<td>14</td>', 'hide-on-phone">1</td>', 'hide-on-phone">0</td>'], false);

        $this->review($old);

        $this->actingAs($this->supervisor)->get('/reports/truck-checks')
            ->assertSee('None. Every deficiency has been reviewed.')
            ->assertDontSee('Rear door latch sticks.');

        $this->assertTrue($reviewed->isReviewed());
    }

    public function test_a11_report_for_one_unit_including_one_out_of_service(): void
    {
        $medic1 = Unit::factory()->create(['name' => 'Medic 1']);
        $medic9 = Unit::factory()->create(['name' => 'Medic 9']);
        $this->failingAt($medic1, '2026-12-03 07:00:00', 'Medic 1 lights out.');
        $this->checkAt($medic9, '2026-12-02 07:00:00');
        $medic9->forceFill(['out_of_service_at' => now()])->save();

        // An out-of-service unit with checks in the range still shows, marked.
        $this->actingAs($this->supervisor)->get('/reports/truck-checks?from=2026-12-01&to=2026-12-15')
            ->assertSeeInOrder(['Medic 9', 'Out of service', '<td>1</td>'], false);

        $this->actingAs($this->supervisor)->get("/reports/truck-checks?unit={$medic9->id}")
            ->assertOk()
            ->assertSee('Dec 1, 2026 to Dec 16, 2026 · Medic 9')
            ->assertSee('for Medic 9')
            ->assertDontSee('Medic 1 lights out.')
            ->assertSeeInOrder(['Total', '<th>1</th>'], false);
    }

    public function test_a11_to_date_before_from_date_is_refused(): void
    {
        $this->actingAs($this->supervisor)
            ->from('/reports/truck-checks')
            ->get('/reports/truck-checks?from=2026-12-10&to=2026-12-01')
            ->assertRedirect('/reports/truck-checks')
            ->assertSessionHasErrors(['to' => 'The To date must be on or after the From date.']);
    }

    public function test_a11_by_unit_csv_has_each_unit_and_the_totals(): void
    {
        $medic1 = Unit::factory()->create(['name' => 'Medic 1']);
        Unit::factory()->create(['name' => 'Medic 2']);
        $this->checkAt($medic1, '2026-12-01 07:00:00');
        $this->failingAt($medic1, '2026-12-02 07:00:00');

        $response = $this->actingAs($this->supervisor)->get('/reports/truck-checks/csv?rows=units&from=2026-12-01&to=2026-12-05');

        $response->assertOk()
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->assertDownload('dutyboard-truck-checks-by-unit-2026-12-01-to-2026-12-05.csv');
        $this->assertSame([
            ['Unit', 'Checks', 'Days with a check', 'Days without a check', 'Checks with deficiencies', 'Deficiencies', 'Checks still open', 'Last check'],
            ['Medic 1', '2', '2', '3', '1', '1', '1', '2026-12-02 07:00'],
            ['Medic 2', '0', '0', '5', '0', '0', '0', ''],
            ['Total', '2', '2', '8', '1', '1', '1', '2026-12-02 07:00'],
        ], $this->csvRows($response));
    }

    public function test_a11_checks_csv_has_every_check_in_the_range_oldest_first(): void
    {
        $medic1 = Unit::factory()->create(['name' => 'Medic 1']);
        $this->checkAt($medic1, '2026-11-30 07:00:00');
        $this->review($this->failingAt($medic1, '2026-12-03 19:30:00'));
        $this->checkAt($medic1, '2026-12-01 07:00:00');

        $response = $this->actingAs($this->supervisor)->get("/reports/truck-checks/csv?rows=checks&from=2026-12-01&to=2026-12-05&unit={$medic1->id}");

        $response->assertOk()->assertDownload('dutyboard-truck-checks-2026-12-01-to-2026-12-05-medic-1.csv');
        $this->assertSame([
            ['Date', 'Time', 'Unit', 'Completed by', 'Checklist version', 'Deficiencies', 'Status', 'Reviewed by', 'Reviewed on', 'Review note'],
            ['2026-12-01', '07:00', 'Medic 1', 'Jordan Alvarez', '1', '0', 'No deficiencies', '', '', ''],
            ['2026-12-03', '19:30', 'Medic 1', 'Jordan Alvarez', '1', '1', 'Reviewed', 'Sam Ortiz', '2026-12-16', 'Tire filled, unit cleared.'],
        ], $this->csvRows($response));
    }

    public function test_a11_deficiencies_csv_has_every_fail_in_the_range_with_its_status(): void
    {
        $medic1 = Unit::factory()->create(['name' => 'Medic 1']);
        $this->failingAt($medic1, '2026-12-02 07:00:00', '=HYPERLINK("x")');
        $this->review($this->checkAt($medic1, '2026-12-01 07:00:00', [
            0 => ['result' => 'fail', 'note' => 'Light bar out.'],
            1 => ['result' => 'fail', 'note' => 'Tire low.'],
        ]));
        $this->failingAt($medic1, '2026-11-20 07:00:00', 'Outside the range.');

        $response = $this->actingAs($this->supervisor)->get('/reports/truck-checks/csv?rows=deficiencies&from=2026-12-01&to=2026-12-05');

        $response->assertOk()->assertDownload('dutyboard-truck-check-deficiencies-2026-12-01-to-2026-12-05.csv');
        $this->assertSame([
            ['Date', 'Time', 'Unit', 'Section', 'Item', 'Note', 'Completed by', 'Status', 'Reviewed by', 'Reviewed on', 'Review note'],
            ['2026-12-01', '07:00', 'Medic 1', 'Exterior', 'Lights', 'Light bar out.', 'Jordan Alvarez', 'Reviewed', 'Sam Ortiz', '2026-12-16', 'Tire filled, unit cleared.'],
            ['2026-12-01', '07:00', 'Medic 1', 'Exterior', 'Tires', 'Tire low.', 'Jordan Alvarez', 'Reviewed', 'Sam Ortiz', '2026-12-16', 'Tire filled, unit cleared.'],
            // A note typed to look like a spreadsheet formula is kept as plain text.
            ['2026-12-02', '07:00', 'Medic 1', 'Exterior', 'Tires', '\'=HYPERLINK("x")', 'Jordan Alvarez', 'Open', '', '', ''],
        ], $this->csvRows($response));
    }

    public function test_every_csv_download_is_written_to_the_audit_log(): void
    {
        $medic1 = Unit::factory()->create(['name' => 'Medic 1']);

        $this->actingAs($this->supervisor)->get('/reports/truck-checks')->assertOk();
        $this->assertSame(0, AuditLog::where('action', 'Downloaded report CSV')->count(), 'Opening the page is not logged.');

        $this->actingAs($this->supervisor)
            ->get("/reports/truck-checks/csv?rows=deficiencies&from=2026-12-01&to=2026-12-05&unit={$medic1->id}")
            ->streamedContent();

        $entry = AuditLog::where('action', 'Downloaded report CSV')->sole();
        $this->assertTrue($entry->user->is($this->supervisor));
        $this->assertTrue($entry->subject_id === $medic1->id);
        $this->assertEquals([
            'report' => 'truck checks',
            'rows' => 'deficiencies',
            'from' => '2026-12-01',
            'to' => '2026-12-05',
            'unit' => 'Medic 1',
        ], $entry->details);

        // A refused download isn't logged.
        $this->actingAs($this->crew)->get('/reports/truck-checks/csv?rows=units')->assertForbidden();
        $this->assertSame(1, AuditLog::where('action', 'Downloaded report CSV')->count());
    }

    public function test_a11_csv_needs_a_known_kind_of_rows(): void
    {
        $this->actingAs($this->supervisor)
            ->from('/reports/truck-checks')
            ->get('/reports/truck-checks/csv?rows=everything')
            ->assertSessionHasErrors('rows');
    }
}
