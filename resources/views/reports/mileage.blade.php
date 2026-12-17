@extends('layouts.app')
@section('title', 'Mileage report')

{{--
    Supervisors and administrators: miles by unit for a date range, with
    totals and CSV downloads (A11). Corrected entries count with their
    corrected values; removed duplicates don't count (decisions 0011, 0012).
--}}

@php
    $query = array_filter([
        'from' => $report->from->toDateString(),
        'to' => $report->to->toDateString(),
        'unit' => $report->unit?->id,
    ]);
@endphp

@section('content')
<div class="row" style="margin-bottom:18px">
    <div>
        <h1>Mileage report</h1>
        <p class="sub" style="margin:0">Miles by unit for a date range. Corrected entries count with their corrected values. Removed duplicates don't count.</p>
    </div>
</div>

@include('reports.partials.tabs')

<form method="GET" action="{{ route('reports.mileage') }}" class="card filters">
    <label>From
        <input type="date" name="from" value="{{ $report->from->toDateString() }}">
        @error('from') <span class="field-error">{{ $message }}</span> @enderror
    </label>
    <label>To
        <input type="date" name="to" value="{{ $report->to->toDateString() }}">
        @error('to') <span class="field-error">{{ $message }}</span> @enderror
    </label>
    <label>Unit
        <select name="unit">
            <option value="">All units</option>
            @foreach ($units as $unit)
                <option value="{{ $unit->id }}" @selected($report->unit?->id === $unit->id)>{{ $unit->name }}{{ $unit->isInService() ? '' : ' (out of service)' }}</option>
            @endforeach
        </select>
    </label>
    <button class="button" type="submit">Show</button>
</form>

@if ($endBelowStart->isNotEmpty())
    <div class="notice warning" role="status">
        {{ $endBelowStart->count() === 1 ? '1 run has' : $endBelowStart->count().' runs have' }} an end reading below the start, so {{ $endBelowStart->count() === 1 ? 'it counts' : 'they count' }} as negative miles in these totals until a supervisor corrects {{ $endBelowStart->count() === 1 ? 'it' : 'them' }}:
        @foreach ($endBelowStart as $entry)
            <a href="{{ route('mileage.show', $entry) }}">{{ $entry->unit->name }}, run {{ $entry->run_number }} on {{ $entry->run_date->format('M j') }}</a>@if (! $loop->last), @endif
        @endforeach
    </div>
@endif

<div class="card">
    <div class="row" style="margin-bottom:12px">
        <h2 style="margin:0">{{ $report->from->format('M j, Y') }} to {{ $report->to->format('M j, Y') }} · {{ $report->unit?->name ?? 'All units' }}</h2>
        <span class="spacer"></span>
        <a class="button small" href="{{ route('reports.mileage.csv', [...$query, 'rows' => 'units']) }}">Download by unit (CSV)</a>
        <a class="button small" href="{{ route('reports.mileage.csv', [...$query, 'rows' => 'runs']) }}">Download every run (CSV)</a>
    </div>

    @if ($rows->isEmpty())
        <p>No units to report on yet.</p>
    @else
        <div class="table-wrap">
            <table>
                <thead>
                <tr>
                    <th>Unit</th>
                    <th>Runs</th>
                    <th>Miles</th>
                    <th class="hide-on-phone">Corrected</th>
                    <th class="hide-on-phone">With warnings</th>
                </tr>
                </thead>
                <tbody>
                @foreach ($rows as $row)
                    <tr>
                        <td>
                            <a href="{{ route('mileage.index', ['unit' => $row->unit->id, 'from' => $report->from->toDateString(), 'to' => $report->to->toDateString()]) }}">{{ $row->unit->name }}</a>
                            @unless ($row->unit->isInService()) <span class="tag">Out of service</span> @endunless
                        </td>
                        <td>{{ number_format($row->runs) }}</td>
                        <td>{{ number_format($row->miles) }}</td>
                        <td class="hide-on-phone">{{ number_format($row->corrected) }}</td>
                        <td class="hide-on-phone">{{ number_format($row->withWarnings) }}</td>
                    </tr>
                @endforeach
                </tbody>
                <tfoot>
                <tr>
                    <th>Total</th>
                    <th>{{ number_format($total->runs) }}</th>
                    <th>{{ number_format($total->miles) }}</th>
                    <th class="hide-on-phone">{{ number_format($total->corrected) }}</th>
                    <th class="hide-on-phone">{{ number_format($total->withWarnings) }}</th>
                </tr>
                </tfoot>
            </table>
        </div>
    @endif
</div>
@endsection
