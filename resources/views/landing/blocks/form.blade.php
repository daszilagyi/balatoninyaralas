@php($fields = \App\Landing\Blocks\FormBlock::fields($data))
@php($controller = $brand['controller'] ?? ($brand['name'] ?? config('app.name')))
@php($inputClass = 'mt-1 block min-h-12 w-full rounded-lg border-2 border-(--line) bg-(--bg) px-3 py-2 text-base text-(--fg) focus:border-(--accent) focus:outline-none aria-invalid:border-red-600')
<section id="{{ $anchor }}">
    <div class="mx-auto max-w-xl px-4 py-10 sm:py-14">
        <div data-form-panel>
            @if (filled($text['title'] ?? null))
                <h2 class="text-2xl font-bold leading-snug tracking-tight sm:text-3xl">{{ $text['title'] }}</h2>
            @endif
            @if (filled($text['intro'] ?? null))
                <p class="mt-3 text-(--muted)">{!! nl2br(e($text['intro'])) !!}</p>
            @endif

            <form id="lead-form" method="post" action="{{ $submit['action'] }}" class="mt-6 space-y-5" data-lead-form
                  data-quiz-incomplete="{{ __('Előbb válaszolj a kérdésekre.') }}"
                  data-error-generic="{{ __('Nem sikerült elküldeni. Kérjük, próbáld újra.') }}"
                  data-error-network="{{ __('Nincs internetkapcsolat, vagy a szerver nem érhető el. Kérjük, próbáld újra.') }}">
                <input type="hidden" name="locale" value="{{ $locale }}">
                @if ($submit['test_token'])
                    <input type="hidden" name="test_token" value="{{ $submit['test_token'] }}">
                @endif
                @foreach (\App\Actions\StoreSubmission::UTM_FIELDS as $utm)
                    <input type="hidden" name="{{ $utm }}" value="" data-utm>
                @endforeach

                {{-- Csapda a robotoknak: ember nem látja és nem tölti ki. --}}
                <div class="absolute -left-[9999px]" aria-hidden="true">
                    <label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label>
                </div>

                @foreach ($fields as $name => $required)
                    <div>
                        <label for="lead-{{ $name }}" class="block font-medium">
                            {{ __(\App\Actions\StoreSubmission::FIELD_LABELS[$name]) }}@if ($required)<span class="text-(--muted)" aria-hidden="true"> *</span>@endif
                        </label>
                        @switch($name)
                            @case('message')
                                <textarea id="lead-{{ $name }}" name="{{ $name }}" rows="4" maxlength="2000" class="{{ $inputClass }}" @required($required)></textarea>
                                @break
                            @case('party_size')
                                <input id="lead-{{ $name }}" name="{{ $name }}" type="number" inputmode="numeric" min="1" max="30" class="{{ $inputClass }}" @required($required)>
                                @break
                            @case('arrival_date')
                                <input id="lead-{{ $name }}" name="{{ $name }}" type="date" class="{{ $inputClass }}" @required($required)>
                                @break
                            @default
                                <input
                                    id="lead-{{ $name }}"
                                    name="{{ $name }}"
                                    type="{{ ['email' => 'email', 'phone' => 'tel'][$name] ?? 'text' }}"
                                    autocomplete="{{ ['first_name' => 'given-name', 'email' => 'email', 'phone' => 'tel'][$name] }}"
                                    maxlength="{{ $name === 'email' ? 254 : 100 }}"
                                    class="{{ $inputClass }}"
                                    @required($required)
                                >
                        @endswitch
                        <p class="mt-1 hidden text-sm font-medium text-red-700 dark:text-red-400" id="lead-{{ $name }}-error" data-error-for="{{ $name }}"></p>
                    </div>
                @endforeach

                @if (($data['callback'] ?? false) === true)
                    <label class="flex min-h-11 items-start gap-3">
                        <input type="checkbox" name="callback" value="1" class="mt-1 size-5 shrink-0 accent-(--accent)">
                        <span>{{ __('Kérek visszahívást telefonon.') }}</span>
                    </label>
                @endif

                <div>
                    <label class="flex min-h-11 items-start gap-3">
                        <input type="checkbox" name="consent_privacy" value="1" required class="mt-1 size-5 shrink-0 accent-(--accent)">
                        <span>
                            {{ __('Hozzájárulok, hogy a(z) :controller a megadott adataimat az ajánlat elkészítéséhez és a kapcsolatfelvételhez kezelje.', ['controller' => $controller]) }}
                            @if (filled($brand['privacy_url'] ?? null))
                                <a href="{{ $brand['privacy_url'] }}" class="text-(--fg) underline" rel="noopener">{{ __('Adatkezelési tájékoztató') }}</a>
                            @endif
                        </span>
                    </label>
                    <p class="mt-1 hidden text-sm font-medium text-red-700 dark:text-red-400" id="lead-consent_privacy-error" data-error-for="consent_privacy"></p>
                </div>

                @if (($data['marketing'] ?? true) === true)
                    <label class="flex min-h-11 items-start gap-3">
                        <input type="checkbox" name="consent_marketing" value="1" class="mt-1 size-5 shrink-0 accent-(--accent)">
                        <span>{{ __('Kérek e-mailben ajánlatokat és újdonságokat (:brand). Bármikor leiratkozhatok.', ['brand' => $brand['name'] ?? config('app.name')]) }}</span>
                    </label>
                @endif

                <p class="hidden rounded-lg border-2 border-red-600 p-3 text-sm font-medium" role="alert" tabindex="-1" data-form-error></p>

                <button type="submit" class="inline-flex min-h-12 w-full items-center justify-center rounded-lg bg-(--accent) px-6 py-3 text-base font-semibold text-(--on-accent) disabled:opacity-60 sm:w-auto" data-sending-label="{{ __('Küldés…') }}">
                    {{ $text['submit_label'] ?? '' }}
                </button>
            </form>
        </div>

        <div class="hidden rounded-2xl border-2 border-(--accent) bg-(--surface) p-6" data-form-success tabindex="-1" role="status">
            <h2 class="text-2xl font-bold">{{ $text['success_title'] ?? '' }}</h2>
            @if (filled($text['success_body'] ?? null))
                <p class="mt-3">{!! nl2br(e($text['success_body'])) !!}</p>
            @endif
        </div>
    </div>
</section>
