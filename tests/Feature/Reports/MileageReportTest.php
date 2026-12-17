<?php

namespace Tests\Feature\Reports;

use App\Actions\Mileage\CorrectRunMileage;
use App\Actions\Mileage\EnterRunMileage;
use App\Actions\Mileage\RemoveDuplicateRun;
use App\Models\AuditLog;
use App\Models\MileageEntry;
use App\Models\Unit;
use App\Models\User;
use App\Support\Csv;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * A11 (mileage part): the mileage report shows miles by unit for a chosen
 * date range, with correct totals, and exports to CSV. Corrected entries
 * count with their corrected values (decision 0011), removed duplicates
 * don't count (decision 0012), and runs with an end below the start are
 * pointed out (decision 0010).
 */
class MileageReportTest extends TestCase
{
    use RefreshDatabase;

    private User $crew;

    private User $supervisor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-16 12:00:00');
        $this->crew = User::factory()->create(['name' => 'Jordan Alvarez']);
        $this->supervisor = User::factory()->supervisor()->create(['name' => 'Sam Ortiz']);
    }

    private function logRun(Unit $unit, string $date, int $start, int $end, string $runNumber = '1041'): MileageEntry
    {
        return app(EnterRunMileage::class)->handle($this->crew, $unit, [
            'run_date' => $date,
            'run_number' => $runNumber,
            'start_odometer' => $start,
            'end_odometer' => $end,
        ], [$this->crew->id], confirmed: true);
    }

    private function correct(MileageEntry $entry, int $end): MileageEntry
    {
        return app(CorrectRunMileage::class)->handle($this->supervisor, $entry, [
            'unit_id' => $entry->unit_id,
            'run_date' => $entry->run_date->toDateString(),
            'run_number' => $entry->run_number,
            'start_odometer' => $entry->start_odometer,
            'end_odometer' => $end,
        ], $entry->crew()->pluck('users.id')->all(), 'End reading typed wrong', $entry->corrections()->count(), confirmed: true);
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
        $this->actingAs($this->crew)->get('/reports/mileage')->assertForbidden();
        $this->actingAs($this->crew)->get('/reports/mileage/csv?rows=units')->assertForbidden();
        $this->actingAs($this->crew)->get('/reports/mileage/csv?rows=runs')->assertForbidden();
        $this->actingAs($this->crew)->get('/')->assertDontSee('Reports');
    }

    public function test_supervisors_and_administrators_see_reports_in_the_top_bar(): void
    {
        $this->actingAs($this->supervisor)->get('/')->assertSee('href="'.route('reports.mileage').'"', false);
        $this->actingAs(User::factory()->administrator()->create())->get('/reports/mileage')->assertOk();
    }

    public function test_a11_shows_miles_by_unit_for_the_date_range_with_totals(): void
    {
        $medic1 = Unit::factory()->create(['name' => 'Medic 1']);
        $medic2 = Unit::factory()->create(['name' => 'Medic 2']);
        Unit::factory()->create(['name' => 'Medic 3']);

        $this->logRun($medic1, '2026-11-30', 1000, 1050, '0999'); // Before the range.
        $this->logRun($medic1, '2026-12-01', 1050, 1076);
        $this->logRun($medic1, '2026-12-10', 1076, 1100);
        $this->logRun($medic2, '2026-12-05', 5000, 5012);
        $this->logRun($medic2, '2026-12-16', 5012, 5020, '1300'); // After the range.

        $response = $this->actingAs($this->supervisor)->get('/reports/mileage?from=2026-12-01&to=2026-12-15')->assertOk();

        $response->assertSeeInOrder(['Dec 1, 2026 to Dec 15, 2026', 'All units']);
        // Unit, runs, miles, corrected, with warnings.
        $response->assertSeeInOrder(['Medic 1', '<td>2</td>', '<td>50</td>', 'Medic 2', '<td>1</td>', '<td>12</td>'], false);
        // An in-service unit with no runs shows as 0 instead of going missing.
        $response->assertSeeInOrder(['Medic 3', '<td>0</td>', '<td>0</td>'], false);
        $response->assertSeeInOrder(['Total', '<th>3</th>', '<th>62</th>'], false);
    }

    public function test_a11_with_no_dates_the_report_covers_this_month_so_far(): void
    {
        $unit = Unit::factory()->create(['name' => 'Medic 1']);
        $this->logRun($unit, '2026-11-30', 1000, 1050, '0999');
        $this->logRun($unit, '2026-12-02', 1050, 1090);

        $this->actingAs($this->supervisor)->get('/reports/mileage')
            ->assertOk()
            ->assertSee('Dec 1, 2026 to Dec 16, 2026')
            ->assertSeeInOrder(['Total', '<th>1</th>', '<th>40</th>'], false);
    }

    public function test_a11_corrected_entries_count_with_their_corrected_values(): void
    {
        $unit = Unit::factory()->create(['name' => 'Medic 1']);
        $entry = $this->logRun($unit, '2026-12-03', 1000, 1900); // Typo: should be 1090.
        $this->correct($entry, 1090);

        $this->actingAs($this->supervisor)->get('/reports/mileage')
            ->assertOk()
            // Runs, miles, corrected, with warnings.
            ->assertSeeInOrder(['Medic 1', '<td>1</td>', '<td>90</td>', 'hide-on-phone">1</td>', 'hide-on-phone">0</td>'], false)
            ->assertDontSee('900');
    }

    public function test_a11_removed_duplicates_do_not_count(): void
    {
        $unit = Unit::factory()->create(['name' => 'Medic 1']);
        $this->logRun($unit, '2026-12-03', 1000, 1030);
        $duplicate = $this->logRun($unit, '2026-12-03', 1000, 1030);
        app(RemoveDuplicateRun::class)->handle(User::factory()->administrator()->create(), $duplicate, 'Same run entered twice');

        $this->actingAs($this->supervisor)->get('/reports/mileage')
            ->assertOk()
            ->assertSeeInOrder(['Total', '<th>1</th>', '<th>30</th>', 'hide-on-phone">0</th>'], false);

        $rows = $this->csvRows($this->actingAs($this->supervisor)->get('/reports/mileage/csv?rows=runs'));
        $this->assertCount(2, $rows); // The header and the one run that counts.
    }

    public function test_a11_runs_with_an_end_below_the_start_count_as_negative_and_are_pointed_out(): void
    {
        $unit = Unit::factory()->create(['name' => 'Medic 1']);
        $this->logRun($unit, '2026-12-03', 1000, 1040);
        $backwards = $this->logRun($unit, '2026-12-04', 1040, 1030, '1077');

        $this->actingAs($this->supervisor)->get('/reports/mileage')
            ->assertOk()
            ->assertSee('1 run has an end reading below the start')
            ->assertSee(route('mileage.show', $backwards), false)
            ->assertSee('Medic 1, run 1077 on Dec 4')
            ->assertSeeInOrder(['Total', '<th>2</th>', '<th>30</th>'], false);
    }

    public function test_a11_report_for_one_unit_including_one_out_of_service(): void
    {
        $medic1 = Unit::factory()->create(['name' => 'Medic 1']);
        $medic9 = Unit::factory()->create(['name' => 'Medic 9']);
        $this->logRun($medic1, '2026-12-03', 1000, 1040);
        $this->logRun($medic9, '2026-12-03', 9000, 9015);
        $medic9->forceFill(['out_of_service_at' => now()])->save();

        // With all units, a unit out of service that had runs is still listed.
        $this->actingAs($this->supervisor)->get('/reports/mileage')
            ->assertSeeInOrder(['Medic 9', 'Out of service', '<td>15</td>', 'Total', '<th>55</th>'], false);

        $this->actingAs($this->supervisor)->get("/reports/mileage?unit={$medic9->id}")
            ->assertOk()
            ->assertSee('Dec 1, 2026 to Dec 16, 2026 · Medic 9')
            ->assertSeeInOrder(['Total', '<th>1</th>', '<th>15</th>'], false);
    }

    public function test_a11_to_date_before_from_date_is_refused(): void
    {
        $this->actingAs($this->supervisor)
            ->from('/reports/mileage')
            ->get('/reports/mileage?from=2026-12-10&to=2026-12-01')
            ->assertRedirect('/reports/mileage')
            ->assertSessionHasErrors(['to' => 'The To date must be on or after the From date.']);
    }

    public function test_a11_by_unit_csv_has_each_unit_and_the_totals(): void
    {
        $medic1 = Unit::factory()->create(['name' => 'Medic 1']);
        $medic2 = Unit::factory()->create(['name' => 'Medic 2']);
        $corrected = $this->logRun($medic1, '2026-12-01', 1000, 1900);
        $this->correct($corrected, 1026);
        $this->logRun($medic1, '2026-12-02', 1026, 1020, '1042'); // End below start.
        $this->logRun($medic2, '2026-12-05', 5000, 5012);

        $response = $this->actingAs($this->supervisor)->get('/reports/mileage/csv?rows=units&from=2026-12-01&to=2026-12-15');

        $response->assertOk()
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->assertDownload('dutyboard-mileage-by-unit-2026-12-01-to-2026-12-15.csv');
        $this->assertSame([
            ['Unit', 'Runs', 'Miles', 'Corrected runs', 'Runs with warnings', 'Runs with end below start'],
            ['Medic 1', '2', '20', '1', '1', '1'],
            ['Medic 2', '1', '12', '0', '0', '0'],
            ['Total', '3', '32', '1', '1', '1'],
        ], $this->csvRows($response));
    }

    public function test_a11_every_run_csv_lists_each_run_oldest_first(): void
    {
        $partner = User::factory()->create(['name' => 'Casey Brooks']);
        $unit = Unit::factory()->create(['name' => 'Medic 1']);
        $first = app(EnterRunMileage::class)->handle($this->crew, $unit, [
            'run_date' => '2026-12-02',
            'run_number' => '1041',
            'start_odometer' => 1000,
            'end_odometer' => 1900,
        ], [$this->crew->id, $partner->id], confirmed: true);
        $this->correct($first, 1026);
        $this->logRun($unit, '2026-12-03', 1030, 1040, '1042'); // Start doesn't match.

        $response = $this->actingAs($this->supervisor)->get("/reports/mileage/csv?rows=runs&unit={$unit->id}");

        $response->assertOk()->assertDownload('dutyboard-mileage-runs-2026-12-01-to-2026-12-16-medic-1.csv');
        $this->assertSame([
            ['Date', 'Unit', 'Run number', 'Start odometer', 'End odometer', 'Miles', 'Crew', 'Entered by', 'Corrected', 'Warnings'],
            ['2026-12-02', 'Medic 1', '1041', '1000', '1026', '26', 'Casey Brooks; Jordan Alvarez', 'Jordan Alvarez', 'Yes', ''],
            ['2026-12-03', 'Medic 1', '1042', '1030', '1040', '10', 'Jordan Alvarez', 'Jordan Alvarez', 'No', "Start doesn't match last end"],
        ], $this->csvRows($response));
    }

    public function test_a11_csv_download_needs_to_say_which_rows(): void
    {
        $this->actingAs($this->supervisor)
            ->from('/reports/mileage')
            ->get('/reports/mileage/csv?rows=everything')
            ->assertRedirect('/reports/mileage')
            ->assertSessionHasErrors('rows');
    }

    public function test_csv_text_that_a_spreadsheet_would_run_as_a_formula_is_kept_as_text(): void
    {
        $this->assertSame("'=HYPERLINK(\"x\")", Csv::cell('=HYPERLINK("x")'));
        $this->assertSame("'+1+1", Csv::cell('+1+1'));
        $this->assertSame("'@SUM(A1)", Csv::cell('@SUM(A1)'));
        $this->assertSame("'-2+3", Csv::cell('-2+3'));
        $this->assertSame('-10', Csv::cell(-10));
        $this->assertSame('Medic 1', Csv::cell('Medic 1'));
        $this->assertSame('', Csv::cell(null));

        $unit = Unit::factory()->create(['name' => '=cmd']);
        $this->logRun($unit, '2026-12-03', 1000, 1040);

        $rows = $this->csvRows($this->actingAs($this->supervisor)->get('/reports/mileage/csv?rows=units'));
        $this->assertSame("'=cmd", $rows[1][0]);
    }

    public function test_every_csv_download_is_written_to_the_audit_log(): void
    {
        $this->actingAs($this->supervisor)->get('/reports/mileage')->assertOk();
        $this->actingAs($this->supervisor)->get('/reports/mileage/csv?rows=runs&from=2026-12-01&to=2026-12-15')->streamedContent();

        $entry = AuditLog::where('action', 'Downloaded report CSV')->sole();
        $this->assertTrue($entry->user->is($this->supervisor));
        $this->assertNull($entry->subject_id);
        $this->assertEquals(['report' => 'mileage', 'rows' => 'runs', 'from' => '2026-12-01', 'to' => '2026-12-15'], $entry->details);
    }
}
