<?php

namespace App\Actions\Checklists;

use App\Models\AuditLog;
use App\Models\ChecklistTemplate;
use App\Models\ChecklistTemplateVersion;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * An administrator saves changes to the truck check checklist (A4).
 *
 * Each save adds a new version rather than changing the old one. New checks
 * use the new version; past checks keep the items they were completed with.
 * Saving with no changes adds nothing.
 */
class SaveChecklist
{
    /**
     * @param  array<int, array<string, mixed>>  $rows  The rows of the checklist editor.
     * @return ChecklistTemplateVersion|null The new version, or null when nothing changed.
     */
    public function handle(User $by, array $rows): ?ChecklistTemplateVersion
    {
        $sections = ChecklistTemplateVersion::sectionsFromRows($rows);

        return DB::transaction(function () use ($by, $sections) {
            // The first save on a new install creates the checklist itself.
            $template = ChecklistTemplate::current() ?? ChecklistTemplate::create(['name' => 'Truck check']);
            $current = $template->latestVersion;

            if ($current && $this->normalize($current->sections) === $this->normalize($sections)) {
                return null;
            }

            $version = $template->versions()->create([
                'version' => ($current->version ?? 0) + 1,
                'sections' => $sections,
                'created_by' => $by->id,
            ]);

            $before = $current ? $this->itemNames($current->sections) : [];
            $after = $this->itemNames($sections);

            AuditLog::record('Updated checklist', $version, [
                'version' => $version->version,
                'items' => count($after),
                'added' => array_values(array_diff($after, $before)),
                'removed' => array_values(array_diff($before, $after)),
            ]);

            return $version;
        });
    }

    /**
     * The sections in a fixed shape. PostgreSQL stores JSON keys in its own
     * order, so a saved version is compared by content, not key order.
     *
     * @param  list<array{name: string, items: list<array{label: string, type: string}>}>  $sections
     * @return list<array{0: string, 1: list<array{0: string, 1: string}>}>
     */
    private function normalize(array $sections): array
    {
        return array_map(fn (array $section) => [
            $section['name'],
            array_map(fn (array $item) => [$item['label'], $item['type']], $section['items']),
        ], $sections);
    }

    /**
     * "Section: Item" for every item, so the audit trail can say what changed.
     *
     * @param  list<array{name: string, items: list<array{label: string, type: string}>}>  $sections
     * @return list<string>
     */
    private function itemNames(array $sections): array
    {
        $names = [];

        foreach ($sections as $section) {
            foreach ($section['items'] as $item) {
                $names[] = "{$section['name']}: {$item['label']}";
            }
        }

        return $names;
    }
}
