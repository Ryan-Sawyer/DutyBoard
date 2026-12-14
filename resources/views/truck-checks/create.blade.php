@extends('layouts.app')
@section('title', 'Truck check')

{{--
    The truck check form crews fill in from a phone (A5).
    Pass / Fail / N/A answers are radio buttons styled as large buttons.
    The note box hides when Pass is chosen (see .pass-fail in app.css), so
    there's no JavaScript. Without that CSS support, the note box just stays visible.
--}}

@section('content')
<h1>Truck check</h1>
<p class="sub">{{ now()->format('D, M j') }} · {{ auth()->user()->name }}</p>

@if (! $version)
    <div class="notice warning">
        There's no checklist yet, so checks can't be started.
        @can('update', App\Models\ChecklistTemplate::class)
            <a href="{{ route('admin.checklist.edit') }}">Set up the checklist</a>.
        @else
            Ask an administrator to set it up.
        @endcan
    </div>
@elseif ($units->isEmpty())
    <div class="notice warning">No units are in service, so there's nothing to check.</div>
@else
    <form method="POST" action="{{ route('truck-checks.store') }}" novalidate>
        @csrf
        <input type="hidden" name="checklist_template_version_id" value="{{ $version->id }}">

        @if ($errors->any())
            <div class="notice error" role="alert">
                @error('checklist_template_version_id') {{ $message }} @else Some items need attention. They're marked below. @enderror
            </div>
        @endif

        <div class="card">
            <label>Unit
                <select id="unit_id" name="unit_id">
                    @foreach ($units as $unit)
                        <option value="{{ $unit->id }}" @selected((int) old('unit_id', $selectedUnit) === $unit->id)>{{ $unit->name }}</option>
                    @endforeach
                </select>
                @error('unit_id') <div class="field-error">{{ $message }}</div> @enderror
            </label>
            <p class="hint" style="margin:0">Checklist version {{ $version->version }}. The date, time, and your name are filled in when you submit.</p>
        </div>

        @foreach (collect($version->items())->groupBy('section') as $section => $items)
            <div class="card">
                <h2>{{ $section }}</h2>

                @foreach ($items as $item)
                    @php($p = $item['position'])

                    @if ($item['type'] === App\Enums\ChecklistItemType::PassFail)
                        <fieldset @class(['item', 'pass-fail', 'has-error' => $errors->has("answers.$p.*")])>
                            <legend>{{ $item['label'] }}</legend>
                            <div class="seg">
                                @foreach (App\Enums\CheckResult::cases() as $result)
                                    <label class="{{ $result->value }}">
                                        <input type="radio" name="answers[{{ $p }}][result]" value="{{ $result->value }}" @checked(old("answers.$p.result") === $result->value)>
                                        <span>{{ $result->label() }}</span>
                                    </label>
                                @endforeach
                            </div>
                            @error("answers.$p.result") <div class="field-error">{{ $message }}</div> @enderror

                            <label class="note">Note <span class="hint">(needed for a Fail)</span>
                                <textarea name="answers[{{ $p }}][note]" rows="2" maxlength="500" placeholder="What's wrong? Don't include patient information.">{{ old("answers.$p.note") }}</textarea>
                            </label>
                            @error("answers.$p.note") <div class="field-error">{{ $message }}</div> @enderror
                        </fieldset>
                    @else
                        <div @class(['item', 'has-error' => $errors->has("answers.$p.*")])>
                            <label>{{ $item['label'] }}
                                @if ($item['type'] === App\Enums\ChecklistItemType::Number)
                                    <input type="number" inputmode="decimal" step="any" name="answers[{{ $p }}][value]" value="{{ old("answers.$p.value") }}">
                                @else
                                    <input type="text" name="answers[{{ $p }}][value]" value="{{ old("answers.$p.value") }}" maxlength="255" autocomplete="off">
                                @endif
                            </label>
                            @error("answers.$p.value") <div class="field-error">{{ $message }}</div> @enderror
                        </div>
                    @endif
                @endforeach
            </div>
        @endforeach

        <button class="button primary full" type="submit">Submit check</button>
        <p class="hint">Once submitted, a check is locked. If something needs correcting, tell a supervisor.</p>
    </form>
@endif
@endsection
