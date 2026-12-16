@extends('layouts.app')
@section('title', "Correct {$entry->unit->name} run {$entry->run_number}")

{{--
    A supervisor corrects a run mileage entry, with a reason (A8).
    The form starts with the entry's current values. Saving keeps the values
    before and after, who, when, and why (decision 0011). Readings that still
    don't add up come back with a warning and a box to confirm them, like the
    crew's form (decision 0010). No JavaScript.
--}}

@section('content')
<p><a href="{{ route('mileage.show', $entry) }}">← {{ $entry->unit->name }} · run {{ $entry->run_number }}</a></p>

<h1>Correct this entry</h1>
<p class="sub">Change only the values that are wrong. The entry keeps a record of what it was before, who corrected it, when, and why.</p>

<form method="POST" action="{{ route('mileage.correct.store', $entry) }}" novalidate>
    @csrf
    <input type="hidden" name="seen_corrections" value="{{ old('seen_corrections', $entry->corrections_count) }}">

    @if ($errors->has('correction'))
        <div class="notice error" role="alert">{{ $errors->first('correction') }}</div>
    @elseif ($errors->has('readings'))
        <div class="notice warning" role="alert">
            <strong>Check the odometer readings.</strong>
            <ul style="margin:6px 0 10px; padding-left:20px">
                @foreach ($errors->get('readings') as $message)
                    <li>{{ $message }}</li>
                @endforeach
            </ul>
            <label class="check-label" style="margin:0">
                <input type="checkbox" name="confirm_readings" value="1">
                These readings are right. Save the correction with the warning.
            </label>
        </div>
    @elseif ($errors->any())
        <div class="notice error" role="alert">Some fields need attention. They're marked below.</div>
    @endif

    <div class="card">
        <label>Unit
            <select name="unit_id">
                @foreach ($units as $unit)
                    <option value="{{ $unit->id }}" @selected((int) old('unit_id', $entry->unit_id) === $unit->id)>
                        {{ $unit->name }}{{ $unit->isInService() ? '' : ' (out of service)' }}
                    </option>
                @endforeach
            </select>
            @error('unit_id') <div class="field-error">{{ $message }}</div> @enderror
        </label>

        <div class="two">
            <label>Date of the run
                <input type="date" name="run_date" value="{{ old('run_date', $entry->run_date->toDateString()) }}" max="{{ now()->toDateString() }}">
                @error('run_date') <div class="field-error">{{ $message }}</div> @enderror
            </label>
            <label>Run number
                <input type="text" name="run_number" value="{{ old('run_number', $entry->run_number) }}" maxlength="30" autocomplete="off">
                @error('run_number') <div class="field-error">{{ $message }}</div> @enderror
            </label>
        </div>

        <div class="two">
            <label>Start odometer
                <input type="number" inputmode="numeric" step="1" min="0" max="{{ $maxOdometer }}" name="start_odometer" value="{{ old('start_odometer', $entry->start_odometer) }}">
                @error('start_odometer') <div class="field-error">{{ $message }}</div> @enderror
            </label>
            <label>End odometer
                <input type="number" inputmode="numeric" step="1" min="0" max="{{ $maxOdometer }}" name="end_odometer" value="{{ old('end_odometer', $entry->end_odometer) }}">
                @error('end_odometer') <div class="field-error">{{ $message }}</div> @enderror
            </label>
        </div>
        <p class="hint" style="margin:0">Whole miles, as shown on the odometer.</p>
    </div>

    <div class="card">
    <fieldset @class(['item', 'has-error' => $errors->has('crew') || $errors->has('crew.*')]) style="padding:0">
        <legend>Crew on the run</legend>
        @php($chosen = array_map('intval', old('crew', $crewIds)))
        <div class="crew-list">
            @foreach ($people as $person)
                <label class="check-label">
                    <input type="checkbox" name="crew[]" value="{{ $person->id }}" @checked(in_array($person->id, $chosen, true))>
                    {{ $person->name }}{{ $person->isActive() ? '' : ' (deactivated)' }}
                </label>
            @endforeach
        </div>
        @error('crew') <div class="field-error">{{ $message }}</div> @enderror
        @error('crew.*') <div class="field-error">{{ $message }}</div> @enderror
    </fieldset>
    </div>

    <div class="card">
        <label>Reason for the correction
            <textarea name="reason" rows="3" maxlength="1000" placeholder="Why, such as &quot;End reading typed wrong, checked against the dashboard&quot;. Don't include patient information." required>{{ old('reason') }}</textarea>
            @error('reason') <div class="field-error">{{ $message }}</div> @enderror
        </label>
    </div>

    <button class="button primary full" type="submit">Save correction</button>
    <p class="hint">Corrections can't be changed or deleted. To fix a correction, correct the entry again.</p>
</form>
@endsection
