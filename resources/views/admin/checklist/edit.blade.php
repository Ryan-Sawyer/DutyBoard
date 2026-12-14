@extends('layouts.app')
@section('title', 'Checklist')

{{--
    Admin → Checklist (A4). One row per item. Saving makes a new version;
    past checks keep the version they were completed with.
--}}

@section('content')
<h1>Checklist</h1>
<p class="sub">
    @if ($version)
        The items crews work through on every truck check. Version {{ $version->version }}, saved {{ $version->created_at->format('M j, Y') }}.
    @else
        The items crews work through on every truck check. There's no checklist yet, so crews can't start checks until you save one.
    @endif
</p>

<form method="POST" action="{{ route('admin.checklist.update') }}" class="card">
    @csrf
    @method('PUT')

    <p class="hint">
        Group items into sections, such as Exterior or Oxygen. A row with no section goes under General.
        Fill in an empty row to add an item, tick Remove to drop one, then save.
        Saving makes a new version, so past checks keep the items they were completed with.
    </p>

    @error('rows') <div class="notice error" role="alert">{{ $message }}</div> @enderror

    <datalist id="section-names">
        @foreach ($sectionNames as $name)
            <option value="{{ $name }}">
        @endforeach
    </datalist>

    <div class="checklist-editor">
        <div class="editor-row editor-head hide-on-phone" aria-hidden="true">
            <span>Section</span><span>Item</span><span>Answered as</span><span>Remove</span>
        </div>

        @foreach ($rows as $i => $row)
            <div @class(['editor-row', 'has-error' => $errors->has("rows.$i.*")])>
                <label><span class="show-on-phone">Section</span>
                    <input name="rows[{{ $i }}][section]" value="{{ $row['section'] ?? '' }}" list="section-names" maxlength="60" placeholder="General" aria-label="Section for row {{ $i + 1 }}">
                </label>
                <label><span class="show-on-phone">Item</span>
                    <input name="rows[{{ $i }}][label]" value="{{ $row['label'] ?? '' }}" maxlength="120" placeholder="New item" aria-label="Item for row {{ $i + 1 }}">
                </label>
                <label><span class="show-on-phone">Answered as</span>
                    <select name="rows[{{ $i }}][type]" aria-label="Answer type for row {{ $i + 1 }}">
                        @foreach ($types as $type)
                            <option value="{{ $type->value }}" @selected(($row['type'] ?? '') === $type->value)>{{ $type->label() }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="remove">
                    <input type="checkbox" name="rows[{{ $i }}][remove]" value="1" @checked(! empty($row['remove'])) aria-label="Remove row {{ $i + 1 }}">
                    <span class="show-on-phone">Remove this item</span>
                </label>
                @foreach (['section', 'label', 'type'] as $field)
                    @error("rows.$i.$field") <div class="field-error">{{ $message }}</div> @enderror
                @endforeach
            </div>
        @endforeach
    </div>

    <p class="hint">Need more rows? Save, and five new empty rows appear at the end.</p>
    <button class="button primary" type="submit">Save checklist</button>
</form>

@if ($history->isNotEmpty())
    <div class="card">
        <h2>Versions</h2>
        <div class="table-wrap">
            <table>
                <thead>
                <tr><th>Version</th><th>Saved</th><th class="hide-on-phone">By</th><th>Items</th></tr>
                </thead>
                <tbody>
                @foreach ($history as $past)
                    <tr>
                        <td>{{ $past->version }}</td>
                        <td>{{ $past->created_at->format('M j, Y') }}<div class="hint show-on-phone">{{ $past->creator?->name }}</div></td>
                        <td class="hide-on-phone">{{ $past->creator?->name ?? '—' }}</td>
                        <td>{{ count($past->items()) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        <p class="hint">Every change is also in the audit log.</p>
    </div>
@endif
@endsection
