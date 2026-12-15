@extends('layouts.app')
@section('title', "{$entry->unit->name} run {$entry->run_number}")

{{-- One saved run mileage entry (A7). Read-only: saved entries are locked. --}}

@section('content')
@can('viewAny', App\Models\MileageEntry::class)
    <p><a href="{{ route('mileage.index') }}">← Run mileage</a></p>
@else
    <p><a href="{{ route('dashboard') }}">← Dashboard</a></p>
@endcan

<div class="row" style="margin-bottom:4px">
    <h1 style="margin:0">{{ $entry->unit->name }} · run {{ $entry->run_number }}</h1>
    @include('mileage.status', ['entry' => $entry])
</div>
<p class="sub">{{ $entry->run_date->format('D, M j, Y') }} · entered by {{ $entry->user->name }} at {{ $entry->entered_at->format('M j, H:i') }}</p>

@if ($entry->hasWarnings())
    <div class="notice warning">
        <strong>Saved with {{ count($entry->warnings) === 1 ? 'a warning' : 'warnings' }}.</strong>
        The crew member confirmed these readings.
        <ul style="margin:6px 0 0; padding-left:20px">
            @foreach ($entry->warningList() as $warning)
                <li>{{ $warning->message($entry->previous_end_odometer) }}</li>
            @endforeach
        </ul>
    </div>
@endif

<div class="card">
    <div class="answer"><span>Start odometer</span><strong>{{ number_format($entry->start_odometer) }}</strong></div>
    <div class="answer"><span>End odometer</span><strong>{{ number_format($entry->end_odometer) }}</strong></div>
    <div @class(['answer', 'fail' => $entry->miles() < 0])><span>Miles</span><strong>{{ number_format($entry->miles()) }}</strong></div>
    @if (! is_null($entry->previous_end_odometer))
        <div class="answer"><span>Unit's last end reading before this run</span><strong>{{ number_format($entry->previous_end_odometer) }}</strong></div>
    @endif
</div>

<div class="card">
    <h2>Crew</h2>
    @foreach ($entry->crew as $person)
        <div class="list-item"><span>{{ $person->name }}</span></div>
    @endforeach
</div>

<p class="hint">Saved entries are locked. Supervisor corrections, which keep the original reading and the reason, are coming next.</p>
@endsection
