@php($steps = \App\Landing\Blocks\QuizBlock::steps($data))
{{--
    JavaScript nélkül minden kérdés egymás alatt látszik, és a válaszok a „form” attribútummal
    az oldal lead-űrlapjához tartoznak (natív beküldés). A landing.js lépésenként mutatja őket.
--}}
<section id="{{ $anchor }}" class="bg-(--surface)" data-quiz data-quiz-steps="{{ count($steps) }}">
    <div class="mx-auto max-w-2xl px-4 py-10 sm:py-14">
        @if (filled($text['title'] ?? null))
            <h2 class="text-2xl font-bold leading-snug tracking-tight sm:text-3xl">{{ $text['title'] }}</h2>
        @endif
        @if (filled($text['intro'] ?? null))
            <p class="mt-3 text-(--muted)">{!! nl2br(e($text['intro'])) !!}</p>
        @endif

        <div class="mt-6 hidden" data-quiz-progress>
            <div class="flex items-center justify-between text-sm font-medium text-(--muted)">
                <span data-quiz-counter aria-live="polite"></span>
            </div>
            <div class="mt-2 h-2 overflow-hidden rounded-full bg-(--line)" aria-hidden="true">
                <div class="h-full w-0 rounded-full bg-(--accent) transition-[width] motion-reduce:transition-none" data-quiz-bar></div>
            </div>
        </div>

        @foreach ($steps as $index => $step)
            @php($stepText = $text['steps'][$index] ?? [])
            @php($multi = ($step['multi'] ?? false) === true)
            <fieldset class="mt-8" data-quiz-step="{{ $index }}" data-key="{{ $step['key'] }}" @if ($multi) data-max="{{ $step['max'] ?? '' }}" @endif>
                <legend class="text-xl font-semibold leading-snug" tabindex="-1">
                    {{ $stepText['question'] ?? '' }}
                </legend>
                @if (filled($stepText['help'] ?? null) || $multi)
                    <p class="mt-1 text-(--muted)">
                        {{ $stepText['help'] ?? '' }}
                        @if ($multi)
                            <span class="block text-sm">{{ filled($step['max'] ?? null) ? __('Legfeljebb :max választható.', ['max' => $step['max']]) : __('Több is választható.') }}</span>
                        @endif
                    </p>
                @endif
                <div class="mt-4 grid gap-3 sm:grid-cols-2">
                    @foreach ($step['options'] ?? [] as $optionIndex => $option)
                        @php($optionText = $stepText['options'][$optionIndex] ?? [])
                        <label class="relative flex min-h-14 cursor-pointer items-start gap-3 rounded-xl border-2 border-(--line) bg-(--bg) p-4 has-checked:border-(--accent) has-focus-visible:outline-3 has-focus-visible:outline-offset-2 has-focus-visible:outline-(--accent)">
                            <input
                                type="{{ $multi ? 'checkbox' : 'radio' }}"
                                name="answers[{{ $step['key'] }}]{{ $multi ? '[]' : '' }}"
                                value="{{ $option['key'] }}"
                                form="lead-form"
                                class="mt-1 size-5 shrink-0 accent-(--accent)"
                            >
                            <span>
                                <span class="block font-medium">{{ $optionText['label'] ?? '' }}</span>
                                @if (filled($optionText['sub'] ?? null))
                                    <span class="block text-sm text-(--muted)">{{ $optionText['sub'] }}</span>
                                @endif
                            </span>
                        </label>
                    @endforeach
                </div>
            </fieldset>
        @endforeach

        <div class="mt-8 hidden flex-wrap items-center justify-between gap-3" data-quiz-nav>
            <button type="button" class="min-h-12 rounded-lg px-4 font-semibold text-(--fg) underline-offset-4 hover:underline disabled:invisible" data-quiz-back>{{ __('Vissza') }}</button>
            <p class="text-sm text-(--muted)" data-quiz-hint aria-live="polite"></p>
            <button type="button" class="inline-flex min-h-12 items-center rounded-lg bg-(--accent) px-6 font-semibold text-(--on-accent) disabled:opacity-50" data-quiz-next data-label-next="{{ __('Tovább') }}" data-label-finish="{{ __('Kész, jöhet az eredmény') }}">{{ __('Tovább') }}</button>
        </div>
    </div>
</section>
