@props(['name', 'label', 'form', 'required' => false, 'hint' => null, 'options' => null, 'empty' => null, 'type' => 'text'])

<div class="mb-3">
    <label @class(['form-label', 'required' => $required]) for="{{ $form }}-{{ $name }}">{{ $label }}</label>
    @if ($options !== null)
        <select class="form-select" id="{{ $form }}-{{ $name }}" name="{{ $name }}" @required($required) {{ $attributes }}>
            @if ($empty !== null)
                <option value="">{{ $empty }}</option>
            @endif
            @foreach ($options as $value => $text)
                <option value="{{ $value }}">{{ $text }}</option>
            @endforeach
        </select>
    @elseif ($type === 'textarea')
        <textarea class="form-control" id="{{ $form }}-{{ $name }}" name="{{ $name }}" @required($required) {{ $attributes }}></textarea>
    @else
        <input class="form-control" type="{{ $type }}" id="{{ $form }}-{{ $name }}" name="{{ $name }}" @required($required) {{ $attributes }}>
    @endif
    @if ($hint)
        <small class="form-hint">{{ $hint }}</small>
    @endif
</div>
