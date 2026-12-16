@extends('layouts.app')
@section('title', 'Run mileage')

{{--
    Supervisors: every run mileage entry, by unit and date, and the ones saved
    with warnings (A7). Removed duplicates are left out, and listed on their
    own tab (decision 0012).
--}}

@section('content')
<div class="row" style="margin-bottom:18px">
    <div>
        <h1>Run mileage</h1>
        <p class="sub" style="margin:0">Entries are newest first. Warnings mark readings that didn't add up.</p>
    </div>
    <span class="spacer"></span>
    <a class="button primary" href="{{ route('mileage.create') }}">Enter run mileage</a>
</div>

<nav class="subtabs" aria-label="Which entries">
    @foreach ($options as $key => $label)
        <a href="{{ route('mileage.index', array_filter([...$filters, 'show' => $key])) }}" @if ($showing === $key) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>

<form method="GET" action="{{ route('mileage.index') }}" class="card filters">
    <input type="hidden" name="show" value="{{ $showing }}">
    <label>Unit
        <select name="unit">
            <option value="">All units</option>
            @foreach ($units as $unit)
                <option value="{{ $unit->id }}" @selected((int) ($filters['unit'] ?? 0) === $unit->id)>{{ $unit->name }}{{ $unit->isInService() ? '' : ' (out of service)' }}</option>
            @endforeach
        </select>
    </label>
    <label>From
        <input type="date" name="from" value="{{ $filters['from'] ?? '' }}">
    </label>
    <label>To
        <input type="date" name="to" value="{{ $filters['to'] ?? '' }}">
    </label>
    <button class="button" type="submit">Show</button>
</form>

<div class="card">
    @if ($entries->isEmpty())
        <p>No entries match.</p>
    @else
        <div class="table-wrap">
            <table>
                <thead>
                <tr>
                    <th>Date</th>
                    <th>Unit</th>
                    <th>Run</th>
                    <th class="hide-on-phone">Start</th>
                    <th class="hide-on-phone">End</th>
                    <th>Miles</th>
                    <th class="hide-on-phone">Entered by</th>
                    <th></th>
                </tr>
                </thead>
                <tbody>
                @foreach ($entries as $entry)
                    <tr>
                        <td><a href="{{ route('mileage.show', $entry) }}">{{ $entry->run_date->format('M j') }}</a></td>
                        <td>{{ $entry->unit->name }}</td>
                        @if ($entry->isRemoved())
                            <td>—</td>
                            <td class="hide-on-phone">—</td>
                            <td class="hide-on-phone">—</td>
                            <td>—</td>
                        @else
                            <td>{{ $entry->run_number }}</td>
                            <td class="hide-on-phone">{{ number_format($entry->start_odometer) }}</td>
                            <td class="hide-on-phone">{{ number_format($entry->end_odometer) }}</td>
                            <td>{{ number_format($entry->miles()) }}</td>
                        @endif
                        <td class="hide-on-phone">{{ $entry->user->name }}</td>
                        <td>@include('mileage.status', ['entry' => $entry])</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif

    @if ($entries->previousPageUrl() || $entries->nextPageUrl())
        <div class="row pager">
            @if ($entries->previousPageUrl())
                <a class="button small" href="{{ $entries->previousPageUrl() }}">← Newer</a>
            @endif
            <span class="spacer"></span>
            @if ($entries->nextPageUrl())
                <a class="button small" href="{{ $entries->nextPageUrl() }}">Older →</a>
            @endif
        </div>
    @endif
</div>
@endsection
