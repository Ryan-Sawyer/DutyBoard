@extends('layouts.app')
@section('title', 'Dashboard')

@section('content')
<h1>Hello, {{ str($user->name)->before(' ') }}</h1>
<p class="sub">Signed in as {{ $user->role->label() }}.</p>

@unless ($user->hasTwoStepSignIn())
    <div class="notice warning">
        Two-step sign-in isn't set up for your account yet.
        <a href="{{ route('account') }}">Set it up on your Account page</a>.
    </div>
@endunless

<div class="card">
    <div class="row">
        <h2 style="margin:0">Truck checks</h2>
        <span class="spacer"></span>
        <a class="button primary" href="{{ route('truck-checks.create') }}">Start a truck check</a>
    </div>
    @if (! is_null($openDeficiencies))
        <p style="margin:12px 0 0">
            @if ($openDeficiencies === 0)
                <span class="tag green">All clear</span> No deficiencies waiting for review.
            @else
                <span class="tag red">{{ $openDeficiencies }} open</span>
                <a href="{{ route('truck-checks.index') }}">{{ $openDeficiencies === 1 ? '1 check has' : "{$openDeficiencies} checks have" }} deficiencies to review</a>
            @endif
        </p>
    @endif
</div>

<div class="card">
    <div class="row">
        <h2 style="margin:0">Run mileage</h2>
        <span class="spacer"></span>
        <a class="button primary" href="{{ route('mileage.create') }}">Enter run mileage</a>
    </div>
</div>

<div class="card">
    <h2>Units</h2>
    @foreach ($units as $unit)
        <div class="list-item">
            <span>
                <strong>{{ $unit->name }}</strong> <span class="hint">· {{ $unit->station->name }} · {{ $unit->description }}</span>
                <span class="hint" style="display:block">
                    @if ($unit->latestTruckCheck)
                        Last checked {{ $unit->latestTruckCheck->submitted_at->format('M j, H:i') }}
                    @else
                        No truck checks yet
                    @endif
                    @if ($unit->latestMileageEntry)
                        · odometer {{ number_format($unit->latestMileageEntry->end_odometer) }}
                    @endif
                </span>
            </span>
            @if ($unit->isInService())
                <span class="tag green">In service</span>
            @else
                <span class="tag red">Out of service</span>
            @endif
        </div>
    @endforeach
</div>

<div class="card">
    <h2>Coming next</h2>
    <p class="hint">The schedule is being built next. See the roadmap in the project repository.</p>
</div>
@endsection
