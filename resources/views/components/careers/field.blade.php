@props(['name', 'label', 'type' => 'text', 'options' => null, 'required' => true, 'optionalText' => 'optional', 'help' => null])

{{-- A labelled text, date, file or select field. The name uses dots for nested fields. --}}
@php
    $id = str_replace('.', '-', $name);
    $parts = explode('.', $name);
    $inputName = array_shift($parts).collect($parts)->map(fn (string $part): string => "[{$part}]")->implode('');
    $error = $errors->first($name);
    $described = collect([$help ? "{$id}-help" : null, $error ? "{$id}-error" : null])->filter()->join(' ');
    $input = 'mt-1 w-full rounded-lg border bg-white px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-stone-200 '.($error ? 'border-red-400' : 'border-stone-300');
@endphp

<div>
    <label for="{{ $id }}" class="block text-sm font-medium text-stone-700">{{ $label }} @unless ($required)<span class="font-normal text-stone-500">({{ $optionalText }})</span>@endunless</label>
    @if ($options)
        <select id="{{ $id }}" name="{{ $inputName }}" class="{{ $input }}" aria-describedby="{{ $described }}" @required($required)>
            <option value="">Choose…</option>
            @foreach ($options as $value => $text)
                <option value="{{ $value }}" @selected(old($name) === (string) $value)>{{ $text }}</option>
            @endforeach
        </select>
    @elseif ($type === 'file')
        <input id="{{ $id }}" name="{{ $inputName }}" type="file" aria-describedby="{{ $described }}" @required($required) {{ $attributes }}
               class="mt-1 block w-full text-sm text-stone-600 file:mr-3 file:rounded-lg file:border-0 file:bg-stone-100 file:px-4 file:py-2 file:text-sm file:font-medium file:text-stone-800 hover:file:bg-stone-200">
    @else
        <input id="{{ $id }}" name="{{ $inputName }}" type="{{ $type }}" value="{{ old($name) }}" class="{{ $input }}" aria-describedby="{{ $described }}" @required($required) {{ $attributes }}>
    @endif
    @if ($help) <p id="{{ $id }}-help" class="mt-1 text-xs text-stone-500">{{ $help }}</p> @endif
    @if ($error) <p id="{{ $id }}-error" class="mt-1 text-xs text-red-600">{{ $error }}</p> @endif
</div>
