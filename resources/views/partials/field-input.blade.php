@php $name = 'data.'.$field['key']; @endphp
<div class="field {{ ($field['type'] ?? '') === 'textarea' ? 'wide' : '' }}">
    <label for="f-{{ $field['key'] }}">{{ $field['label'] }}</label>
    @switch($field['type'])
        @case('textarea')
            <textarea id="f-{{ $field['key'] }}" name="data[{{ $field['key'] }}]">{{ old($name, $values[$field['key']] ?? '') }}</textarea>
            @break
        @case('select')
            <select id="f-{{ $field['key'] }}" name="data[{{ $field['key'] }}]">
                <option value="">Choose</option>
                @foreach($field['options'] as $option)
                    <option value="{{ $option }}" @selected(old($name, $values[$field['key']] ?? '') === $option)>{{ $option }}</option>
                @endforeach
            </select>
            @break
        @case('number')
            <input id="f-{{ $field['key'] }}" type="number" step="0.01" min="0" name="data[{{ $field['key'] }}]" value="{{ old($name, $values[$field['key']] ?? '') }}">
            @break
        @case('date')
            <input id="f-{{ $field['key'] }}" type="date" name="data[{{ $field['key'] }}]" value="{{ old($name, $values[$field['key']] ?? '') }}">
            @break
        @default
            <input id="f-{{ $field['key'] }}" type="text" name="data[{{ $field['key'] }}]" value="{{ old($name, $values[$field['key']] ?? '') }}">
    @endswitch
    @error($name)<div class="err">{{ $message }}</div>@enderror
</div>
