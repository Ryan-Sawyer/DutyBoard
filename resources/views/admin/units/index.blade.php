@extends('layouts.app')
@section('title', 'Units')

@section('content')
<div class="row" style="margin-bottom:18px">
    <div>
        <h1>Units</h1>
        <p class="sub" style="margin:0">Every truck the agency runs.</p>
    </div>
    <span class="spacer"></span>
    <a class="button primary" href="{{ route('admin.units.create') }}">Add a unit</a>
</div>

<div class="card">
    @if ($units->isEmpty())
        <p>No units yet. Add your first one to start using truck checks and schedules.</p>
    @else
        <div class="table-wrap">
            <table>
                <thead>
                <tr>
                    <th>Unit</th>
                    <th class="hide-on-phone">Description</th>
                    <th class="hide-on-phone">Station</th>
                    <th>Status</th>
                    <th></th>
                </tr>
                </thead>
                <tbody>
                @foreach ($units as $unit)
                    <tr @class(['inactive' => ! $unit->isInService()])>
                        <td>{{ $unit->name }}<div class="hint show-on-phone">{{ $unit->description }}@if ($unit->description)<br>@endif{{ $unit->station->name }}</div></td>
                        <td class="hide-on-phone">{{ $unit->description }}</td>
                        <td class="hide-on-phone">{{ $unit->station->name }}</td>
                        <td>
                            @if ($unit->isInService())
                                <span class="tag green">In service</span>
                            @else
                                <span class="tag amber">Out of service</span>
                                <div class="hint">Since {{ $unit->out_of_service_at->format('M j, Y') }}</div>
                            @endif
                        </td>
                        <td class="actions">
                            <a class="button small" href="{{ route('admin.units.edit', $unit) }}">Edit</a>
                            @if ($unit->isInService())
                                <form method="POST" action="{{ route('admin.units.out-of-service', $unit) }}">
                                    @csrf
                                    <button class="button small" type="submit">Take out of service</button>
                                </form>
                            @else
                                <form method="POST" action="{{ route('admin.units.return-to-service', $unit) }}">
                                    @csrf
                                    <button class="button small" type="submit">Return to service</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
    <p class="hint">Out-of-service units don't appear on new truck checks or schedules. Their history stays in the records.</p>
</div>
@endsection
