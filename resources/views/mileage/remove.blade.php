@extends('layouts.app')
@section('title', "Remove duplicate {$entry->unit->name} run {$entry->run_number}")

{{--
    An administrator removes a run that was logged twice (decision 0012).
    The row stays, with its values cleared and who removed it, when, and why.
    The values it held stay in the run's history. No JavaScript.
--}}

@section('content')
<p><a href="{{ route('mileage.show', $entry) }}">← {{ $entry->unit->name }} · run {{ $entry->run_number }}</a></p>

<h1>Remove duplicate run</h1>
<p class="sub">Use this when the same run was entered twice. It stops counting in mileage, and the unit's next run is checked against the run before it.</p>

<form method="POST" action="{{ route('mileage.remove.store', $entry) }}" novalidate>
    @csrf

    @if ($errors->has('removal'))
        <div class="notice error" role="alert">{{ $errors->first('removal') }}</div>
    @endif

    <div class="card">
        <div class="answer"><span>Unit</span><strong>{{ $entry->unit->name }}</strong></div>
        <div class="answer"><span>Date of the run</span><strong>{{ $entry->run_date->format('D, M j, Y') }}</strong></div>
        <div class="answer"><span>Run number</span><strong>{{ $entry->run_number }}</strong></div>
        <div class="answer"><span>Odometer</span><strong>{{ number_format($entry->start_odometer) }} → {{ number_format($entry->end_odometer) }}</strong></div>
        <div class="answer"><span>Entered by</span><strong>{{ $entry->user->name }} at {{ $entry->entered_at->format('M j, H:i') }}</strong></div>
        <div class="answer"><span>Crew</span><strong>{{ $entry->crew->pluck('name')->join(', ') ?: 'Nobody' }}</strong></div>
    </div>

    <div class="card">
        <label>Why is this run a duplicate?
            <textarea name="reason" rows="3" maxlength="1000" placeholder="Such as &quot;Same run entered twice, run 1041 at 14:02 is the one to keep&quot;. Don't include patient information." required>{{ old('reason') }}</textarea>
            @error('reason') <div class="field-error">{{ $message }}</div> @enderror
        </label>
    </div>

    <button class="button primary full" type="submit">Remove duplicate</button>
    <p class="hint">The run isn't deleted. Its run number, readings, and crew are cleared, and its page shows "Duplicate removed by" your name, the time, and the reason. The values it held stay in its history. This can't be undone.</p>
</form>
@endsection
