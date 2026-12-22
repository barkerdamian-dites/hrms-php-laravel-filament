@props(['question'])

{{-- One question of an opening's application form. --}}
@php
    use App\Enums\ApplicationQuestionType as Type;

    $type = $question['type'];
    $id = 'answer-'.$question['id'];
    $name = "answers[{$question['id']}]";
    $key = "answers.{$question['id']}";
    $error = $errors->first($key) ?: $errors->first("{$key}.*");
    $old = old($key);
    $isGroup = in_array($type, [Type::YesNo, Type::SingleChoice, Type::MultipleChoice], true);
    $choices = $type === Type::YesNo ? ['Yes', 'No'] : $question['choices'];
    $describedBy = collect([$question['help'] ? "{$id}-help" : null, $error ? "{$id}-error" : null])->filter()->join(' ');
    $input = 'w-full rounded-lg border bg-white px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-stone-200 '.($error ? 'border-red-400' : 'border-stone-300');
@endphp

<{{ $isGroup ? 'fieldset' : 'div' }} @if ($isGroup && $describedBy) aria-describedby="{{ $describedBy }}" @endif>
    <{{ $isGroup ? 'legend' : 'label' }} @unless ($isGroup) for="{{ $id }}" @endunless class="block text-sm font-medium text-stone-700">
        {{ $question['label'] }}
        @unless ($question['required']) <span class="font-normal text-stone-500">(optional)</span> @endunless
    </{{ $isGroup ? 'legend' : 'label' }}>
    @if ($question['help'])
        <p id="{{ $id }}-help" class="mt-0.5 text-xs text-stone-500">{{ $question['help'] }}</p>
    @endif

    <div class="mt-1.5">
        @if ($isGroup)
            @php $multiple = $type === Type::MultipleChoice; @endphp
            <div @class(['gap-2', 'flex' => $type === Type::YesNo, 'grid sm:grid-cols-2' => $type !== Type::YesNo])>
                @foreach ($choices as $choice)
                    <label @class([
                        'flex cursor-pointer items-center gap-2.5 rounded-lg border bg-white px-3 py-2 text-sm text-stone-700 transition hover:border-stone-500 has-checked:border-stone-900 has-checked:bg-stone-100',
                        'border-red-400' => $error,
                        'border-stone-300' => ! $error,
                    ])>
                        <input type="{{ $multiple ? 'checkbox' : 'radio' }}" name="{{ $name }}{{ $multiple ? '[]' : '' }}" value="{{ $choice }}" class="size-4 shrink-0 accent-stone-900"
                               @checked($multiple ? in_array($choice, (array) $old, true) : $old === $choice)
                               @required($question['required'] && ! $multiple)>
                        <span class="min-w-0 [overflow-wrap:anywhere]">{{ $choice }}</span>
                    </label>
                @endforeach
            </div>
        @elseif ($type === Type::LongText)
            <textarea id="{{ $id }}" name="{{ $name }}" rows="4" maxlength="5000" class="{{ $input }}" aria-describedby="{{ $describedBy }}" @required($question['required'])>{{ is_string($old) ? $old : '' }}</textarea>
        @else
            <input id="{{ $id }}" name="{{ $name }}" value="{{ is_string($old) ? $old : '' }}" class="{{ $input }} {{ $type === Type::ShortText ? '' : 'sm:max-w-56' }}" aria-describedby="{{ $describedBy }}"
                   @if ($type === Type::Number) type="number" step="any" @elseif ($type === Type::Date) type="date" @else type="text" maxlength="255" @endif
                   @required($question['required'])>
        @endif
    </div>
    @if ($error)
        <p id="{{ $id }}-error" class="mt-1 text-xs text-red-600">{{ $error }}</p>
    @endif
</{{ $isGroup ? 'fieldset' : 'div' }}>
