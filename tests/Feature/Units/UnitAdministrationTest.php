<?php

namespace Tests\Feature\Units;

use App\Models\AuditLog;
use App\Models\Station;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * A3: An Administrator can add, edit, and take out of service a unit.
 *
 * A12 (in part): changes to units are recorded in the audit trail.
 */
class UnitAdministrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_a3_administrator_can_add_a_unit(): void
    {
        $admin = User::factory()->administrator()->create();
        $station = Station::factory()->create();

        $this->actingAs($admin)->post('/admin/units', [
            'name' => 'Medic 4',
            'description' => 'Type III ambulance',
            'station_id' => $station->id,
        ])->assertRedirect('/admin/units')->assertSessionHasNoErrors();

        $unit = Unit::where('name', 'Medic 4')->firstOrFail();
        $this->assertTrue($unit->station->is($station));
        $this->assertSame('Type III ambulance', $unit->description);
        $this->assertTrue($unit->isInService());

        $this->assertDatabaseHas('audit_log', [
            'user_id' => $admin->id,
            'action' => 'Created unit',
            'subject_id' => $unit->id,
        ]);
    }

    public function test_a3_first_unit_on_a_new_install_also_creates_the_station(): void
    {
        $admin = User::factory()->administrator()->create();

        $this->actingAs($admin)->get('/admin/units/create')
            ->assertOk()->assertSee('Station name');

        $this->actingAs($admin)->post('/admin/units', [
            'name' => 'Medic 1',
            'station_name' => 'Station 1',
        ])->assertRedirect('/admin/units')->assertSessionHasNoErrors();

        $station = Station::sole();
        $this->assertSame('Station 1', $station->name);
        $this->assertTrue(Unit::sole()->station->is($station));
        $this->assertDatabaseHas('audit_log', ['action' => 'Created station', 'subject_id' => $station->id]);
    }

    public function test_a3_a_station_must_be_chosen_once_one_exists(): void
    {
        $admin = User::factory()->administrator()->create();
        Station::factory()->create();

        $this->actingAs($admin)->post('/admin/units', ['name' => 'Medic 1'])
            ->assertSessionHasErrors('station_id');

        $this->assertSame(0, Unit::count());
    }

    public function test_a3_unit_names_must_be_unique(): void
    {
        $admin = User::factory()->administrator()->create();
        $existing = Unit::factory()->create(['name' => 'Medic 1']);

        $this->actingAs($admin)->post('/admin/units', [
            'name' => ' Medic 1 ',
            'station_id' => $existing->station_id,
        ])->assertSessionHasErrors(['name' => 'Another unit already has that name.']);
    }

    public function test_a3_administrator_can_edit_a_unit(): void
    {
        $admin = User::factory()->administrator()->create();
        $unit = Unit::factory()->create(['name' => 'Medic 1', 'description' => 'Type I ambulance']);
        $otherStation = Station::factory()->create();

        $this->actingAs($admin)->put("/admin/units/{$unit->id}", [
            'name' => 'Medic 1',
            'description' => 'Reserve',
            'station_id' => $otherStation->id,
        ])->assertRedirect('/admin/units')->assertSessionHasNoErrors();

        $unit->refresh();
        $this->assertSame('Reserve', $unit->description);
        $this->assertTrue($unit->station->is($otherStation));

        $entry = AuditLog::where('action', 'Updated unit')->firstOrFail();
        $this->assertEqualsCanonicalizing(['description', 'station_id'], $entry->details['changed']);
    }

    public function test_a3_editing_a_unit_can_keep_its_own_name(): void
    {
        $admin = User::factory()->administrator()->create();
        $unit = Unit::factory()->create(['name' => 'Medic 1']);

        $this->actingAs($admin)->put("/admin/units/{$unit->id}", [
            'name' => 'Medic 1',
            'station_id' => $unit->station_id,
        ])->assertSessionHasNoErrors();
    }

    public function test_a3_administrator_can_take_a_unit_out_of_service_and_back(): void
    {
        $admin = User::factory()->administrator()->create();
        $unit = Unit::factory()->create();

        $this->actingAs($admin)->post("/admin/units/{$unit->id}/out-of-service");
        $this->assertFalse($unit->fresh()->isInService());
        $this->assertFalse(Unit::inService()->whereKey($unit->id)->exists());

        $this->post("/admin/units/{$unit->id}/return-to-service");
        $this->assertTrue($unit->fresh()->isInService());

        $this->assertSame(
            ['Took unit out of service', 'Returned unit to service'],
            AuditLog::where('subject_type', $unit->getMorphClass())
                ->where('subject_id', $unit->id)
                ->orderBy('id')->pluck('action')->all(),
        );
    }

    public function test_a3_taking_a_unit_out_of_service_twice_keeps_the_first_date(): void
    {
        $admin = User::factory()->administrator()->create();
        $unit = Unit::factory()->create(['out_of_service_at' => now()->subWeek()]);
        $since = $unit->fresh()->out_of_service_at;

        $this->actingAs($admin)->post("/admin/units/{$unit->id}/out-of-service");

        $this->assertTrue($unit->fresh()->out_of_service_at->equalTo($since));
        $this->assertDatabaseMissing('audit_log', ['action' => 'Took unit out of service']);
    }

    /** @return array<string, array{string}> */
    public static function nonAdministratorRoles(): array
    {
        return ['Crew' => ['crew'], 'Supervisor' => ['supervisor']];
    }

    #[DataProvider('nonAdministratorRoles')]
    public function test_a3_only_administrators_can_manage_units(string $role): void
    {
        $person = User::factory()->create(['role' => $role]);
        $unit = Unit::factory()->create();

        $this->actingAs($person);
        $this->get('/admin/units')->assertForbidden();
        $this->get('/admin/units/create')->assertForbidden();
        $this->get("/admin/units/{$unit->id}/edit")->assertForbidden();
        $this->post('/admin/units', ['name' => 'Medic 9'])->assertForbidden();
        $this->put("/admin/units/{$unit->id}", ['name' => 'Renamed'])->assertForbidden();
        $this->post("/admin/units/{$unit->id}/out-of-service")->assertForbidden();

        $this->assertTrue($unit->fresh()->isInService());
        $this->assertSame(1, Unit::count());
    }

    #[DataProvider('nonAdministratorRoles')]
    public function test_a3_units_link_is_hidden_from_non_administrators(string $role): void
    {
        $this->actingAs(User::factory()->create(['role' => $role]))
            ->get('/')->assertOk()->assertDontSee('/admin/units');
    }

    public function test_a3_units_list_shows_in_service_units_first(): void
    {
        $admin = User::factory()->administrator()->create();
        Unit::factory()->outOfService()->create(['name' => 'Medic 1']);
        Unit::factory()->create(['name' => 'Medic 2']);
        Unit::factory()->create(['name' => 'Medic 3']);

        $this->actingAs($admin)->get('/admin/units')
            ->assertOk()
            ->assertSeeInOrder(['Medic 2', 'Medic 3', 'Medic 1'])
            ->assertSee('Out of service');
    }
}
