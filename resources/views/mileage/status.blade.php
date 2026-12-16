{{-- A small tag showing whether an entry was saved with odometer warnings. --}}
@if ($entry->hasWarnings())
    <span class="tag amber" title="{{ collect($entry->warningList())->map->label()->join(', ') }}">Warning</span>
@else
    <span class="tag green">OK</span>
@endif
