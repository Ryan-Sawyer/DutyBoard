<?php

namespace Tests\Feature\TruckChecks;

use App\Actions\Checklists\SaveChecklist;
use App\Actions\TruckChecks\SubmitTruckCheck;
use App\Models\ChecklistTemplateVersion;
use App\Models\TruckCheck;
use App\Models\Unit;
use App\Models\User;

/** Shared set-up for the truck check tests: a small checklist and quick ways to submit against it. */
trait CreatesChecklist
{
    /**
     * Positions: 0 Lights (pass/fail), 1 Tires (pass/fail), 2 Main O2 psi (number), 3 Seal number (text).
     *
     * @return list<array{section: string, label: string, type: string}>
     */
    protected function checklistRows(): array
    {
        return [
            ['section' => 'Exterior', 'label' => 'Lights', 'type' => 'pass_fail'],
            ['section' => 'Exterior', 'label' => 'Tires', 'type' => 'pass_fail'],
            ['section' => 'Oxygen', 'label' => 'Main O2 psi', 'type' => 'number'],
            ['section' => 'Oxygen', 'label' => 'Seal number', 'type' => 'text'],
        ];
    }

    protected function createChecklist(?array $rows = null): ChecklistTemplateVersion
    {
        return app(SaveChecklist::class)->handle(User::factory()->administrator()->create(), $rows ?? $this->checklistRows());
    }

    /** Answers for every item in checklistRows(), all passing, with any overrides by position. */
    protected function passingAnswers(array $overrides = []): array
    {
        return array_replace([
            0 => ['result' => 'pass'],
            1 => ['result' => 'pass'],
            2 => ['value' => '2000'],
            3 => ['value' => 'A1234'],
        ], $overrides);
    }

    protected function submitCheck(Unit $unit, ChecklistTemplateVersion $version, array $overrides = [], ?User $by = null): TruckCheck
    {
        return app(SubmitTruckCheck::class)->handle($by ?? User::factory()->create(), $unit, $version, $this->passingAnswers($overrides));
    }

    /** A submitted check with one Fail. */
    protected function checkWithDeficiency(?Unit $unit = null, ?ChecklistTemplateVersion $version = null): TruckCheck
    {
        return $this->submitCheck(
            $unit ?? Unit::factory()->create(),
            $version ?? $this->createChecklist(),
            [1 => ['result' => 'fail', 'note' => 'Front left tire is low.']],
        );
    }
}
