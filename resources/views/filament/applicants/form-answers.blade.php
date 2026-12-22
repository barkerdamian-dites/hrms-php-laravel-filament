{{-- What the applicant answered on the opening's application form. --}}
<dl class="divide-y divide-gray-950/5 dark:divide-white/10">
    @foreach ($answers ?? $getRecord()->form_answers as $entry)
        @php
            $type = \App\Enums\ApplicationQuestionType::tryFrom($entry['type']);
            $answer = $entry['answer'];
            if (filled($answer) && $type === \App\Enums\ApplicationQuestionType::Date) {
                $answer = \Illuminate\Support\Carbon::parse($answer)->format('j F Y');
            }
        @endphp
        <div class="grid gap-1 py-3 first:pt-0 last:pb-0 sm:grid-cols-5 sm:gap-6">
            <dt class="text-sm font-medium text-gray-600 sm:col-span-2 dark:text-gray-300">{{ $entry['question'] }}</dt>
            <dd class="text-sm text-gray-950 sm:col-span-3 dark:text-white">
                @if (blank($answer))
                    <span class="text-gray-400 dark:text-gray-500">Not answered</span>
                @elseif (is_array($answer))
                    <ul class="flex flex-wrap gap-1.5">
                        @foreach ($answer as $choice)
                            <li><x-filament::badge color="gray">{{ $choice }}</x-filament::badge></li>
                        @endforeach
                    </ul>
                @else
                    <span class="whitespace-pre-line [overflow-wrap:anywhere]">{{ $answer }}</span>
                @endif
            </dd>
        </div>
    @endforeach
</dl>
