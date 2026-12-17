{{-- The reports, as tabs. The date range and unit carry over from one report to the other. --}}
@php
    $carry = array_filter([
        'from' => $report->from->toDateString(),
        'to' => $report->to->toDateString(),
        'unit' => $report->unit?->id,
    ]);
@endphp
<nav class="subtabs" aria-label="Reports">
    <a href="{{ route('reports.mileage', $carry) }}" @if (request()->routeIs('reports.mileage')) aria-current="page" @endif>Mileage</a>
    <a href="{{ route('reports.truck-checks', $carry) }}" @if (request()->routeIs('reports.truck-checks')) aria-current="page" @endif>Truck checks</a>
</nav>
