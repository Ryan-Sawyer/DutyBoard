{{-- A check's status as a tag: no issues, reviewed, or how many deficiencies are open. --}}
@if (! $check->hasDeficiencies())
    <span class="tag green">No issues</span>
@elseif ($check->isReviewed())
    <span class="tag blue">Reviewed</span>
@else
    <span class="tag red">{{ $check->deficiency_count }} open</span>
@endif
