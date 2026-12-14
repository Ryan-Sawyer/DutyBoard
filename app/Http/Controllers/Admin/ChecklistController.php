<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Checklists\SaveChecklist;
use App\Enums\ChecklistItemType;
use App\Http\Controllers\Controller;
use App\Http\Requests\ChecklistRequest;
use App\Models\ChecklistTemplate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Admin → Checklist: the items crews work through on a truck check (A4).
 *
 * Only administrators can reach this screen (App\Policies\ChecklistTemplatePolicy).
 * Saving adds a new version (App\Actions\Checklists\SaveChecklist), so past
 * checks keep the items they were completed with.
 */
class ChecklistController extends Controller
{
    /** Empty rows at the end of the editor, for adding items. */
    private const BLANK_ROWS = 5;

    public function edit(): View
    {
        Gate::authorize('update', ChecklistTemplate::class);

        $template = ChecklistTemplate::current();
        $version = $template?->latestVersion;

        $rows = array_map(fn (array $item) => [
            'section' => $item['section'],
            'label' => $item['label'],
            'type' => $item['type']->value,
        ], $version?->items() ?? []);

        for ($i = 0; $i < self::BLANK_ROWS; $i++) {
            $rows[] = ['section' => '', 'label' => '', 'type' => ChecklistItemType::PassFail->value];
        }

        return view('admin.checklist.edit', [
            'version' => $version,
            'rows' => old('rows', $rows),
            'sectionNames' => array_column($version->sections ?? [], 'name'),
            'types' => ChecklistItemType::cases(),
            'history' => $template
                ? $template->versions()->with('creator')->orderByDesc('version')->limit(10)->get()
                : collect(),
        ]);
    }

    public function update(ChecklistRequest $request, SaveChecklist $saveChecklist): RedirectResponse
    {
        $version = $saveChecklist->handle($request->user(), $request->validated('rows'));

        return redirect()->route('admin.checklist.edit')->with('status', $version
            ? "Saved as version {$version->version}. New truck checks use it. Past checks keep the items they were completed with."
            : 'No changes to save.');
    }
}
