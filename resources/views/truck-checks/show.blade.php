@extends('layouts.app')
@section('title', "{$check->unit->name} truck check")

{{-- One submitted check, every answer, and its review (A5, A6). Read-only: submitted checks are locked. --}}

@section('content')
@can('viewAny', App\Models\TruckCheck::class)
    <p><a href="{{ route('truck-checks.index') }}">← Truck checks</a></p>
@else
    <p><a href="{{ route('dashboard') }}">← Dashboard</a></p>
@endcan

<div class="row" style="margin-bottom:4px">
    <h1 style="margin:0">{{ $check->unit->name }} truck check</h1>
    @include('truck-checks.status', ['check' => $check])
</div>
<p class="sub">
    {{ $check->submitted_at->format('D, M j, Y · H:i') }} · {{ $check->user->name }} · checklist version {{ $check->checklistVersion->version }}
</p>

@if ($check->hasDeficiencies())
    <div class="card">
        <h2>{{ $check->deficiency_count === 1 ? '1 deficiency' : "{$check->deficiency_count} deficiencies" }}</h2>
        @foreach ($check->answers->filter->isFail() as $answer)
            <div class="deficiency">
                <span class="tag red">Fail</span> <strong>{{ $answer->label }}</strong> <span class="hint">· {{ $answer->section }}</span>
                <div>{{ $answer->note }}</div>
            </div>
        @endforeach

        @if ($check->isReviewed())
            <div class="review">
                <strong>Reviewed by {{ $check->reviewer->name }}</strong> <span class="hint">· {{ $check->reviewed_at->format('M j, Y · H:i') }}</span>
                <div>{{ $check->review_note }}</div>
            </div>
        @elseif (auth()->user()->can('review', $check))
            <form method="POST" action="{{ route('truck-checks.review', $check) }}" class="review-form">
                @csrf
                <label>Review note
                    <textarea name="review_note" rows="3" maxlength="1000" placeholder="What was done, such as &quot;Bulb replaced, unit cleared to run&quot;. Don't include patient information." required>{{ old('review_note') }}</textarea>
                    @error('review_note') <div class="field-error">{{ $message }}</div> @enderror
                </label>
                <button class="button primary" type="submit">Mark reviewed</button>
            </form>
        @else
            <p class="hint">Waiting for a supervisor to review.</p>
        @endif
    </div>
@endif

@foreach ($sections as $section => $answers)
    <div class="card">
        <h2>{{ $section }}</h2>
        @foreach ($answers as $answer)
            <div @class(['answer', 'fail' => $answer->isFail()])>
                <span>{{ $answer->label }}</span>
                <strong>{{ $answer->displayAnswer() }}</strong>
                @if ($answer->note)
                    <div class="answer-note">{{ $answer->note }}</div>
                @endif
            </div>
        @endforeach
    </div>
@endforeach

<p class="hint">Submitted checks are locked. Supervisors can review them, but nobody can change the answers.</p>
@endsection
