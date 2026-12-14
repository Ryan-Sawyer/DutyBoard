@extends('layouts.app')
@section('title', $unit->exists ? "Edit {$unit->name}" : 'Add a unit')

{{-- One form for both adding and editing a unit. --}}

@section('content')
<p><a href="{{ route('admin.units.index') }}">← Units</a></p>
<h1>{{ $unit->exists ? "Edit {$unit->name}" : 'Add a unit' }}</h1>
<p class="sub">{{ $unit->exists ? 'Change its name, description, or station.' : 'Crews pick this unit when they start a truck check.' }}</p>

<form method="POST" action="{{ $unit->exists ? route('admin.units.update', $unit) : route('admin.units.store') }}" class="card">
    @csrf
    @if ($unit->exists) @method('PUT') @endif

    <div class="two">
        <label>Name or number
            <input id="name" name="name" value="{{ old('name', $unit->name) }}" placeholder="Medic 1" required>
            @error('name') <div class="field-error">{{ $message }}</div> @enderror
        </label>
        <label>Description <span class="hint">(optional)</span>
            <input id="description" name="description" value="{{ old('description', $unit->description) }}" placeholder="Type I ambulance">
            @error('description') <div class="field-error">{{ $message }}</div> @enderror
        </label>

        @if ($stations->isEmpty())
            {{-- A new install has no stations yet, so the first one is named here. --}}
            <label>Station name
                <input id="station_name" name="station_name" value="{{ old('station_name') }}" placeholder="Station 1" required>
                <span class="hint">Your first station. You only need to enter this once.</span>
                @error('station_name') <div class="field-error">{{ $message }}</div> @enderror
            </label>
        @else
            <label>Station
                <select id="station_id" name="station_id">
                    @foreach ($stations as $station)
                        <option value="{{ $station->id }}" @selected((string) old('station_id', $unit->station_id ?? $stations->first()->id) === (string) $station->id)>{{ $station->name }}</option>
                    @endforeach
                </select>
                @error('station_id') <div class="field-error">{{ $message }}</div> @enderror
            </label>
        @endif
    </div>

    <button class="button primary" type="submit">{{ $unit->exists ? 'Save changes' : 'Add unit' }}</button>
</form>
@endsection
