<?php

namespace App\Models;

use App\Enums\ChecklistItemType;
use App\Models\Concerns\StoresTimesInUtc;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * One saved version of the checklist: its sections and items, in order.
 *
 * Versions are never changed or deleted. Editing the checklist adds a new
 * version, so checks completed against an older one keep their items (A4).
 */
#[Fillable(['checklist_template_id', 'version', 'sections', 'created_by'])]
class ChecklistTemplateVersion extends Model
{
    use StoresTimesInUtc;

    // Rows never change, so there's no updated_at.
    const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['sections' => 'array', 'created_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Checklist versions cannot be changed. Save a new version instead.'));
        static::deleting(fn () => throw new LogicException('Checklist versions cannot be deleted.'));
    }

    /**
     * Every item, in order, numbered from 0. The number is how the truck
     * check form refers to each item.
     *
     * @return list<array{position: int, section: string, label: string, type: ChecklistItemType}>
     */
    public function items(): array
    {
        $items = [];

        foreach ($this->sections as $section) {
            foreach ($section['items'] as $item) {
                $items[] = [
                    'position' => count($items),
                    'section' => $section['name'],
                    'label' => $item['label'],
                    'type' => ChecklistItemType::from($item['type']),
                ];
            }
        }

        return $items;
    }

    /**
     * Turns the rows of the checklist editor into sections.
     *
     * Rows with no item name, or marked for removal, are left out. A row with
     * no section goes in "General". Sections keep the order they first appear in.
     *
     * @param  array<int, array{section?: string|null, label?: string|null, type?: string|null, remove?: mixed}>  $rows
     * @return list<array{name: string, items: list<array{label: string, type: string}>}>
     */
    public static function sectionsFromRows(array $rows): array
    {
        $sections = [];

        foreach ($rows as $row) {
            $label = trim((string) ($row['label'] ?? ''));

            if ($label === '' || ! empty($row['remove'])) {
                continue;
            }

            $name = trim((string) ($row['section'] ?? '')) ?: 'General';
            $sections[$name][] = ['label' => $label, 'type' => (string) ($row['type'] ?? '')];
        }

        $result = [];

        foreach ($sections as $name => $items) {
            $result[] = ['name' => (string) $name, 'items' => $items];
        }

        return $result;
    }

    /** @return BelongsTo<ChecklistTemplate, $this> */
    public function template(): BelongsTo
    {
        return $this->belongsTo(ChecklistTemplate::class, 'checklist_template_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
