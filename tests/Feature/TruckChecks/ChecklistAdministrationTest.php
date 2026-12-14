<?php

namespace Tests\Feature\TruckChecks;

use App\Models\ChecklistTemplateVersion;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

/**
 * A4: An Administrator can create and edit the truck check checklist
 * (sections, items, Pass/Fail/N/A, number, or text). Edits create a new
 * version; past checks keep the version they were completed with.
 */
class ChecklistAdministrationTest extends TestCase
{
    use CreatesChecklist;
    use RefreshDatabase;

    public function test_a4_administrator_can_create_the_first_checklist(): void
    {
        $admin = User::factory()->administrator()->create();

        $this->actingAs($admin)->get('/admin/checklist')
            ->assertOk()->assertSee("There's no checklist yet", false);

        $this->actingAs($admin)->put('/admin/checklist', ['rows' => [
            ...$this->checklistRows(),
            ['section' => '', 'label' => 'Keys on hook', 'type' => 'pass_fail'],
            ['section' => '', 'label' => '', 'type' => 'pass_fail'],
        ]])->assertRedirect('/admin/checklist')->assertSessionHasNoErrors();

        $version = ChecklistTemplateVersion::sole();
        $this->assertSame(1, $version->version);
        $this->assertSame(['Exterior', 'Oxygen', 'General'], array_column($version->sections, 'name'));
        $this->assertCount(5, $version->items());
        $this->assertSame('number', $version->items()[2]['type']->value);

        $this->assertDatabaseHas('audit_log', [
            'user_id' => $admin->id,
            'action' => 'Updated checklist',
            'subject_id' => $version->id,
        ]);
    }

    public function test_a4_editing_the_checklist_creates_a_new_version(): void
    {
        $admin = User::factory()->administrator()->create();
        $first = $this->createChecklist();

        $rows = $this->checklistRows();
        $rows[1]['remove'] = '1';
        $rows[] = ['section' => 'Oxygen', 'label' => 'Portable tanks full', 'type' => 'pass_fail'];

        $this->actingAs($admin)->put('/admin/checklist', ['rows' => $rows])
            ->assertRedirect('/admin/checklist')
            ->assertSessionHas('status', fn ($status) => str_contains($status, 'version 2'));

        $latest = $first->template->versions()->orderByDesc('version')->first();
        $this->assertSame(2, $latest->version);
        $this->assertSame(['Lights', 'Main O2 psi', 'Seal number', 'Portable tanks full'], array_column($latest->items(), 'label'));

        // The first version is untouched.
        $this->assertSame(['Lights', 'Tires', 'Main O2 psi', 'Seal number'], array_column($first->fresh()->items(), 'label'));

        $audit = $latest->template->versions()->count();
        $this->assertSame(2, $audit);
        $this->assertDatabaseHas('audit_log', ['action' => 'Updated checklist', 'subject_id' => $latest->id]);
    }

    public function test_a4_past_checks_keep_the_items_they_were_completed_with(): void
    {
        $admin = User::factory()->administrator()->create();
        $version = $this->createChecklist();
        $check = $this->submitCheck(Unit::factory()->create(), $version);

        $rows = $this->checklistRows();
        $rows[0]['label'] = 'Emergency lights';
        $this->actingAs($admin)->put('/admin/checklist', ['rows' => $rows])->assertSessionHasNoErrors();

        $check->refresh();
        $this->assertSame(1, $check->checklistVersion->version);
        $this->assertSame('Lights', $check->answers->first()->label);

        $this->actingAs($admin)->get("/truck-checks/{$check->id}")
            ->assertOk()->assertSee('Lights')->assertDontSee('Emergency lights');
    }

    public function test_a4_saving_without_changes_adds_no_version(): void
    {
        $admin = User::factory()->administrator()->create();
        $this->createChecklist();

        $this->actingAs($admin)->put('/admin/checklist', ['rows' => [
            ...$this->checklistRows(),
            ['section' => '', 'label' => '', 'type' => 'pass_fail'],
        ]])->assertSessionHas('status', 'No changes to save.');

        $this->assertSame(1, ChecklistTemplateVersion::count());
    }

    public function test_a4_the_checklist_needs_at_least_one_item(): void
    {
        $admin = User::factory()->administrator()->create();

        $this->actingAs($admin)->put('/admin/checklist', ['rows' => [
            ['section' => 'Exterior', 'label' => '', 'type' => 'pass_fail'],
        ]])->assertSessionHasErrors(['rows' => 'The checklist needs at least one item.']);

        $this->assertSame(0, ChecklistTemplateVersion::count());
    }

    public function test_a4_items_in_a_section_need_different_names(): void
    {
        $admin = User::factory()->administrator()->create();

        $this->actingAs($admin)->put('/admin/checklist', ['rows' => [
            ['section' => 'Exterior', 'label' => 'Lights', 'type' => 'pass_fail'],
            ['section' => 'Exterior', 'label' => 'lights', 'type' => 'pass_fail'],
        ]])->assertSessionHasErrors('rows');

        $this->assertSame(0, ChecklistTemplateVersion::count());
    }

    public function test_a4_item_types_are_limited_to_the_three_kinds(): void
    {
        $admin = User::factory()->administrator()->create();

        $this->actingAs($admin)->put('/admin/checklist', ['rows' => [
            ['section' => 'Exterior', 'label' => 'Lights', 'type' => 'photo'],
        ]])->assertSessionHasErrors('rows.0.type');
    }

    public function test_a4_only_administrators_can_change_the_checklist(): void
    {
        foreach ([User::factory()->create(), User::factory()->supervisor()->create()] as $user) {
            $this->actingAs($user)->get('/admin/checklist')->assertForbidden();
            $this->actingAs($user)->put('/admin/checklist', ['rows' => $this->checklistRows()])->assertForbidden();
        }

        $this->assertSame(0, ChecklistTemplateVersion::count());
    }

    public function test_a4_saved_versions_cannot_be_changed_or_deleted(): void
    {
        $version = $this->createChecklist();

        try {
            $version->update(['sections' => []]);
            $this->fail('A saved checklist version was changed.');
        } catch (LogicException) {
        }

        $this->expectException(LogicException::class);
        $version->delete();
    }
}
