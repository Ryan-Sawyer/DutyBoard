<?php

namespace Tests\Feature;

use App\Models\Concerns\StoresTimesInUtc;
use App\Models\MileageEntry;
use App\Models\TruckCheck;
use App\Models\Unit;
use App\Models\User;
use App\Providers\AppServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\Feature\TruckChecks\CreatesChecklist;
use Tests\TestCase;

/**
 * The agency's time zone (APP_TIMEZONE, decision 0013). Times are stored in
 * UTC and shown in agency time, and a day means the agency's day: a check
 * at 7:30 PM in Chicago counts on that day, not the next one in UTC.
 */
class TimeZoneTest extends TestCase
{
    use CreatesChecklist;
    use RefreshDatabase;

    /** Work in a time zone, as APP_TIMEZONE does when the app starts. */
    private function useTimezone(string $timezone): void
    {
        config(['app.timezone' => $timezone]);
        date_default_timezone_set($timezone);
    }

    protected function tearDown(): void
    {
        date_default_timezone_set('UTC');

        parent::tearDown();
    }

    /** A check submitted on Dec 16 at 7:30 PM in Chicago, which is Dec 17 at 01:30 in UTC. */
    private function eveningCheckInChicago(): TruckCheck
    {
        $this->useTimezone('America/Chicago');
        $version = $this->createChecklist();
        $this->travelTo('2026-12-16 19:30:00');

        return $this->submitCheck(Unit::factory()->create(['name' => 'Medic 1']), $version);
    }

    public function test_times_are_stored_in_utc_and_read_in_agency_time(): void
    {
        $check = $this->eveningCheckInChicago();

        $this->assertSame('2026-12-17 01:30:00', DB::table('truck_checks')->value('submitted_at'));

        $submitted = $check->fresh()->submitted_at;
        $this->assertSame('America/Chicago', $submitted->getTimezone()->getName());
        $this->assertSame('2026-12-16 19:30', $submitted->format('Y-m-d H:i'));
    }

    public function test_records_made_before_the_setting_show_in_agency_time(): void
    {
        // Every install so far ran in UTC, so its records are already in UTC.
        $check = $this->eveningCheckInChicago();
        $this->useTimezone('UTC');
        $this->assertSame('2026-12-17 01:30', $check->fresh()->submitted_at->format('Y-m-d H:i'));

        $this->useTimezone('America/New_York');
        $this->assertSame('2026-12-16 20:30', $check->fresh()->submitted_at->format('Y-m-d H:i'));
    }

    public function test_an_evening_check_counts_on_its_own_day_in_the_list_and_the_report(): void
    {
        $check = $this->eveningCheckInChicago();
        $supervisor = User::factory()->supervisor()->create();
        $this->travelTo('2026-12-16 21:00:00');

        $this->actingAs($supervisor)->get('/truck-checks?status=all&from=2026-12-16&to=2026-12-16')
            ->assertOk()
            ->assertSee(route('truck-checks.show', $check))
            ->assertSee('Dec 16, 19:30');
        $this->actingAs($supervisor)->get('/truck-checks?status=all&from=2026-12-17&to=2026-12-17')
            ->assertOk()
            ->assertDontSee(route('truck-checks.show', $check));

        $this->actingAs($supervisor)->get(route('truck-checks.show', $check))
            ->assertOk()
            ->assertSee('Wed, Dec 16, 2026 · 19:30');

        $this->actingAs($supervisor)->get('/reports/truck-checks?from=2026-12-16&to=2026-12-16')
            ->assertOk()
            ->assertSee('<td>1 of 1</td>', false)
            ->assertSee('Dec 16, 19:30');

        $csv = $this->actingAs($supervisor)->get('/reports/truck-checks/csv?rows=checks&from=2026-12-16&to=2026-12-16')
            ->assertOk()
            ->streamedContent();
        $lines = array_values(array_filter(explode("\n", substr($csv, strlen("\u{FEFF}")))));
        $this->assertCount(2, $lines);
        $this->assertSame(['2026-12-16', '19:30', 'Medic 1'], array_slice(str_getcsv($lines[1], escape: ''), 0, 3));
    }

    public function test_the_day_is_the_agency_day_east_of_utc_too(): void
    {
        // 8 AM on Dec 17 in Tokyo is still Dec 16 in UTC.
        $this->useTimezone('Asia/Tokyo');
        $this->travelTo('2026-12-17 08:00:00');
        $crew = User::factory()->create();
        $unit = Unit::factory()->create();

        $this->actingAs($crew)->get('/mileage/create')
            ->assertOk()
            ->assertSee('value="2026-12-17" max="2026-12-17"', false);

        $this->actingAs($crew)->post('/mileage', [
            'unit_id' => $unit->id,
            'run_date' => '2026-12-17',
            'run_number' => '1041',
            'start_odometer' => 48210,
            'end_odometer' => 48236,
            'crew' => [$crew->id],
        ])->assertSessionHasNoErrors();

        // A run's date has no time of day, so it's stored as the day given.
        $this->assertSame('2026-12-17', DB::table('mileage_entries')->value('run_date'));
        $this->assertSame('2026-12-17', MileageEntry::sole()->run_date->toDateString());
    }

    public function test_a_date_set_from_a_carbon_keeps_its_own_day(): void
    {
        $this->useTimezone('Asia/Tokyo');

        $entry = new MileageEntry;
        $entry->run_date = Carbon::parse('2026-12-17');

        $this->assertSame('2026-12-17', $entry->getAttributes()['run_date']);
    }

    public function test_a_time_in_a_query_is_compared_as_utc(): void
    {
        $this->eveningCheckInChicago();

        $this->assertSame(1, TruckCheck::where('submitted_at', '>=', Carbon::parse('2026-12-16 19:00'))->count());
        $this->assertSame(0, TruckCheck::where('submitted_at', '>=', Carbon::parse('2026-12-16 20:00'))->count());
    }

    public function test_the_database_clock_is_utc_whatever_the_agency_time_zone(): void
    {
        $this->useTimezone('America/Chicago');

        $this->assertSame('UTC', DB::selectOne("select current_setting('TimeZone') as zone")->zone);
    }

    public function test_an_unknown_time_zone_stops_the_app_with_a_clear_message(): void
    {
        config(['app.timezone' => 'Central']);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('APP_TIMEZONE is set to "Central", which isn\'t a time zone name.');

        (new AppServiceProvider($this->app))->register();
    }

    public function test_every_model_stores_times_in_utc(): void
    {
        foreach (glob(app_path('Models/*.php')) as $file) {
            $class = 'App\\Models\\'.basename($file, '.php');

            $this->assertContains(StoresTimesInUtc::class, class_uses_recursive($class), "{$class} must use StoresTimesInUtc.");
        }
    }
}
