@extends('layouts.app')
@section('title', 'Truck checks')

{{-- Supervisors: checks with deficiencies to review (A6), and history by unit and date. --}}

@section('content')
<div class="row" style="margin-bottom:18px">
    <div>
        <h1>Truck checks</h1>
        <p class="sub" style="margin:0">
            @if ($openCount === 0)
                Nothing waiting for review.
            @else
                {{ $openCount === 1 ? '1 check has' : "{$openCount} checks have" }} deficiencies waiting for review.
            @endif
        </p>
    </div>
    <span class="spacer"></span>
    <a class="button primary" href="{{ route('truck-checks.create') }}">Start a truck check</a>
</div>

<nav class="subtabs" aria-label="Which checks">
    @foreach ($statuses as $key => $label)
        <a href="{{ route('truck-checks.index', array_filter([...$filters, 'status' => $key])) }}" @if ($status === $key) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>

<form method="GET" action="{{ route('truck-checks.index') }}" class="card filters">
    <input type="hidden" name="status" value="{{ $status }}">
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
    @if ($checks->isEmpty())
        <p>{{ $status === 'open' ? 'Nothing waiting for review. All units are clear.' : 'No checks match.' }}</p>
    @else
        <div class="table-wrap">
            <table>
                <thead>
                <tr>
                    <th>Submitted</th>
                    <th>Unit</th>
                    <th class="hide-on-phone">Completed by</th>
                    <th>Status</th>
                </tr>
                </thead>
                <tbody>
                @foreach ($checks as $check)
                    <tr>
                        <td><a href="{{ route('truck-checks.show', $check) }}">{{ $check->submitted_at->format('M j, H:i') }}</a></td>
                        <td>{{ $check->unit->name }}<div class="hint show-on-phone">{{ $check->user->name }}</div></td>
                        <td class="hide-on-phone">{{ $check->user->name }}</td>
                        <td>@include('truck-checks.status', ['check' => $check])</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif

    @if ($checks->previousPageUrl() || $checks->nextPageUrl())
        <div class="row pager">
            @if ($checks->previousPageUrl())
                <a class="button small" href="{{ $checks->previousPageUrl() }}">← Newer</a>
            @endif
            <span class="spacer"></span>
            @if ($checks->nextPageUrl())
                <a class="button small" href="{{ $checks->nextPageUrl() }}">Older →</a>
            @endif
        </div>
    @endif
</div>
@endsection
