@extends('layouts.app')
@section('title', 'Truck check report')

{{--
    Supervisors and administrators: truck checks by unit for a date range,
    the days each unit went without a check, and deficiencies, with CSV
    downloads (A11). Open deficiencies are listed from any date, because an
    old Fail nobody has reviewed is still open.
--}}

@php
    $query = array_filter([
        'from' => $report->from->toDateString(),
        'to' => $report->to->toDateString(),
        'unit' => $report->unit?->id,
    ]);
    $daysSoFar = $report->daysSoFar();
@endphp

@section('content')
<div class="row" style="margin-bottom:18px">
    <div>
        <h1>Truck check report</h1>
        <p class="sub" style="margin:0">Checks by unit for a date range, the days each unit went without a check, and deficiencies.</p>
    </div>
</div>

@include('reports.partials.tabs')

<form method="GET" action="{{ route('reports.truck-checks') }}" class="card filters">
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

<div class="card">
    <div class="row" style="margin-bottom:12px">
        <h2 style="margin:0">{{ $report->from->format('M j, Y') }} to {{ $report->to->format('M j, Y') }} · {{ $report->unit?->name ?? 'All units' }}</h2>
        <span class="spacer"></span>
        <a class="button small" href="{{ route('reports.truck-checks.csv', [...$query, 'rows' => 'units']) }}">Download by unit (CSV)</a>
        <a class="button small" href="{{ route('reports.truck-checks.csv', [...$query, 'rows' => 'checks']) }}">Download every check (CSV)</a>
        <a class="button small" href="{{ route('reports.truck-checks.csv', [...$query, 'rows' => 'deficiencies']) }}">Download every deficiency (CSV)</a>
    </div>

    @if ($rows->isEmpty())
        <p>No units to report on yet.</p>
    @else
        <p class="sub">
            @if ($daysSoFar === 0)
                This range hasn't started yet, so no days are counted as missed.
            @else
                {{ $daysSoFar === 1 ? '1 day' : "{$daysSoFar} days" }} counted, up to {{ $report->to->min(today())->format('M j') }}. Days after today aren't counted as missed.
            @endif
        </p>
        <div class="table-wrap">
            <table>
                <thead>
                <tr>
                    <th>Unit</th>
                    <th>Checks</th>
                    <th>Days with a check</th>
                    <th>Days without</th>
                    <th class="hide-on-phone">With deficiencies</th>
                    <th class="hide-on-phone">Still open</th>
                    <th class="hide-on-phone">Last check</th>
                </tr>
                </thead>
                <tbody>
                @foreach ($rows as $row)
                    <tr>
                        <td>
                            <a href="{{ route('truck-checks.index', ['status' => 'all', 'unit' => $row->unit->id, 'from' => $report->from->toDateString(), 'to' => $report->to->toDateString()]) }}">{{ $row->unit->name }}</a>
                            @unless ($row->unit->isInService()) <span class="tag">Out of service</span> @endunless
                        </td>
                        <td>{{ number_format($row->checks) }}</td>
                        <td>{{ number_format($row->daysChecked) }} of {{ number_format($daysSoFar) }}</td>
                        <td>{{ number_format($row->daysWithoutCheck) }}</td>
                        <td class="hide-on-phone">{{ number_format($row->withDeficiencies) }}</td>
                        <td class="hide-on-phone">{{ number_format($row->open) }}</td>
                        <td class="hide-on-phone">{{ $row->lastCheckedAt?->format('M j, H:i') ?? 'None in range' }}</td>
                    </tr>
                @endforeach
                </tbody>
                <tfoot>
                <tr>
                    <th>Total</th>
                    <th>{{ number_format($total->checks) }}</th>
                    <th></th>
                    <th>{{ number_format($total->daysWithoutCheck) }}</th>
                    <th class="hide-on-phone">{{ number_format($total->withDeficiencies) }}</th>
                    <th class="hide-on-phone">{{ number_format($total->open) }}</th>
                    <th class="hide-on-phone"></th>
                </tr>
                </tfoot>
            </table>
        </div>
    @endif
</div>

<div class="card">
    <h2>Open deficiencies</h2>
    <p class="sub">Fail answers on checks no supervisor has reviewed yet, from any date{{ $report->unit ? ', for '.$report->unit->name : '' }}. Open a check to mark it reviewed.</p>

    @if ($openDeficiencies->isEmpty())
        <p>None. Every deficiency has been reviewed.</p>
    @else
        <div class="table-wrap">
            <table>
                <thead>
                <tr>
                    <th>Submitted</th>
                    <th>Unit</th>
                    <th>Item</th>
                    <th class="hide-on-phone">Note</th>
                    <th class="hide-on-phone">Completed by</th>
                </tr>
                </thead>
                <tbody>
                @foreach ($openDeficiencies as $answer)
                    <tr>
                        <td><a href="{{ route('truck-checks.show', $answer->truckCheck) }}">{{ $answer->truckCheck->submitted_at->format('M j, H:i') }}</a></td>
                        <td>{{ $answer->truckCheck->unit->name }}</td>
                        <td>{{ $answer->section }}: {{ $answer->label }}</td>
                        <td class="hide-on-phone">{{ $answer->note }}</td>
                        <td class="hide-on-phone">{{ $answer->truckCheck->user->name }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
@endsection
