{{-- Small tags showing whether an entry has odometer warnings, and whether a supervisor corrected it. --}}
@if ($entry->hasWarnings())
    <span class="tag amber" title="{{ collect($entry->warningList())->map->label()->join(', ') }}">Warning</span>
@else
    <span class="tag green">OK</span>
@endif
@if ($entry->isCorrected())
    <span class="tag blue">Corrected</span>
@endif
