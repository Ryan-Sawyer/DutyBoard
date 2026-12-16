@extends('layouts.app')
@section('title', "{$entry->unit->name} run {$entry->run_number}")

{{--
    One saved run mileage entry (A7), with its correction history (A8).
    Saved entries are locked. Supervisors change one only by a correction,
    which keeps the values before and after (decision 0011).
--}}

@section('content')
@can('viewAny', App\Models\MileageEntry::class)
    <p><a href="{{ route('mileage.index') }}">← Run mileage</a></p>
@else
    <p><a href="{{ route('dashboard') }}">← Dashboard</a></p>
@endcan

<div class="row" style="margin-bottom:4px">
    <h1 style="margin:0">{{ $entry->unit->name }} · run {{ $entry->run_number }}</h1>
    @include('mileage.status', ['entry' => $entry])
    @can('correct', $entry)
        <span class="spacer"></span>
        <a class="button" href="{{ route('mileage.correct', $entry) }}">Correct this entry</a>
    @endcan
</div>
<p class="sub">{{ $entry->run_date->format('D, M j, Y') }} · entered by {{ $entry->user->name }} at {{ $entry->entered_at->format('M j, H:i') }}</p>

@if ($entry->hasWarnings())
    <div class="notice warning">
        <strong>{{ count($entry->warnings) === 1 ? 'Warning' : 'Warnings' }}.</strong>
        These readings don't add up.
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

@if ($entry->corrections->isNotEmpty())
    <div class="card">
        <h2>Corrections</h2>
        <p class="hint" style="margin-top:0">Oldest first. The first correction shows what was originally entered.</p>
        @foreach ($entry->corrections as $correction)
            <div class="review">
                <strong>Corrected by {{ $correction->user->name }}</strong> <span class="hint">· {{ $correction->created_at->format('M j, Y · H:i') }}</span>
                <div>{{ $correction->reason }}</div>
                <ul style="margin:6px 0 0; padding-left:20px">
                    @foreach ($correction->changedFields() as $field)
                        @php
                            $change = $correction->field_changes[$field];
                            $show = fn ($value) => match ($field) {
                                'unit_id' => $unitNames[$value] ?? 'Unknown unit',
                                'run_date' => \Illuminate\Support\Carbon::parse($value)->format('D, M j, Y'),
                                'start_odometer', 'end_odometer' => number_format($value),
                                'crew' => collect($value)->map(fn ($id) => $personNames[$id] ?? 'Unknown person')->sort()->join(', ') ?: 'Nobody',
                                'warnings' => collect($value)->map(fn ($warning) => \App\Enums\MileageWarning::from($warning)->label())->join(', ') ?: 'None',
                                default => $value,
                            };
                        @endphp
                        <li>{{ $fieldLabels[$field] }}: {{ $show($change['from']) }} → {{ $show($change['to']) }}</li>
                    @endforeach
                </ul>
            </div>
        @endforeach
    </div>
@endif

<p class="hint">Saved entries are locked. A supervisor can correct one, and every correction keeps what it was before, who corrected it, when, and why.</p>
@endsection
