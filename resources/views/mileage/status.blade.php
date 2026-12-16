{{-- Small tags showing whether an entry has odometer warnings, whether a supervisor corrected it, and whether it was removed as a duplicate. --}}
@if ($entry->isRemoved())
    <span class="tag" title="Removed by {{ $entry->removedBy?->name }}">Duplicate removed</span>
@else
    @if ($entry->hasWarnings())
        <span class="tag amber" title="{{ collect($entry->warningList())->map->label()->join(', ') }}">Warning</span>
    @else
        <span class="tag green">OK</span>
    @endif
    @if ($entry->isCorrected())
        <span class="tag blue">Corrected</span>
    @endif
@endif
