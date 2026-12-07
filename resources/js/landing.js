/**
 * Landing: kvíz lépésenként + lead-űrlap beküldése.
 *
 * Fokozatos javítás: JavaScript nélkül minden kérdés látszik, és az űrlap natívan
 * küld (a kvízválaszok a `form` attribútummal tartoznak az űrlaphoz). Ez a modul
 * lépésenként mutatja a kérdéseket, megjegyzi a válaszokat (sessionStorage),
 * a háttérben küld, és a mérési eseményeket a dataLayer-be teszi.
 * Személyes adat csak a beküldéskor hagyja el a böngészőt.
 */

const dataLayer = (window.dataLayer = window.dataLayer || []);
const track = (event, extra = {}) => dataLayer.push({ event, ...extra });

const storageKey = `landing:${location.pathname}`;

function loadAnswers() {
    try {
        return JSON.parse(sessionStorage.getItem(storageKey) || '{}');
    } catch {
        return {};
    }
}

function saveAnswers(answers) {
    try {
        sessionStorage.setItem(storageKey, JSON.stringify(answers));
    } catch {
        // Privát mód / tele tárhely: a kvíz enélkül is működik.
    }
}

function stepInputs(step) {
    return [...step.querySelectorAll('input[name^="answers["]')];
}

function isAnswered(step) {
    return stepInputs(step).some((input) => input.checked);
}

function setupQuiz(quiz) {
    const steps = [...quiz.querySelectorAll('[data-quiz-step]')];
    if (steps.length === 0) {
        return null;
    }

    const nav = quiz.querySelector('[data-quiz-nav]');
    const back = quiz.querySelector('[data-quiz-back]');
    const next = quiz.querySelector('[data-quiz-next]');
    const hint = quiz.querySelector('[data-quiz-hint]');
    const progress = quiz.querySelector('[data-quiz-progress]');
    const counter = quiz.querySelector('[data-quiz-counter]');
    const bar = quiz.querySelector('[data-quiz-bar]');
    let current = 0;
    let started = false;

    // Visszatöltés: a korábban megadott válaszok (ugyanabban a lapfülben).
    const saved = loadAnswers();
    steps.forEach((step) => {
        const value = saved[step.dataset.key];
        const values = Array.isArray(value) ? value : [value];
        stepInputs(step).forEach((input) => {
            input.checked = values.includes(input.value);
        });
    });

    const remember = () => {
        const answers = {};
        steps.forEach((step) => {
            const checked = stepInputs(step).filter((input) => input.checked).map((input) => input.value);
            if (checked.length) {
                answers[step.dataset.key] = step.dataset.max !== undefined ? checked : checked[0];
            }
        });
        saveAnswers(answers);
    };

    const enforceMax = (step) => {
        const max = parseInt(step.dataset.max || '', 10);
        if (!max) {
            return;
        }
        const inputs = stepInputs(step);
        const full = inputs.filter((input) => input.checked).length >= max;
        inputs.forEach((input) => {
            input.disabled = full && !input.checked;
        });
    };

    const show = (index, focus = true) => {
        current = Math.max(0, Math.min(index, steps.length - 1));
        steps.forEach((step, i) => {
            step.hidden = i !== current;
        });
        const last = current === steps.length - 1;
        back.disabled = current === 0;
        next.textContent = last ? next.dataset.labelFinish : next.dataset.labelNext;
        next.disabled = !isAnswered(steps[current]);
        hint.textContent = '';
        counter.textContent = `${current + 1} / ${steps.length}`;
        bar.style.width = `${((current + 1) / steps.length) * 100}%`;
        enforceMax(steps[current]);
        if (focus) {
            steps[current].querySelector('legend')?.focus({ preventScroll: false });
        }
    };

    quiz.addEventListener('change', (event) => {
        const step = event.target.closest('[data-quiz-step]');
        if (!step) {
            return;
        }
        if (!started) {
            started = true;
            track('quiz_started');
        }
        enforceMax(step);
        remember();
        next.disabled = !isAnswered(steps[current]);
    });

    back.addEventListener('click', () => show(current - 1));

    next.addEventListener('click', () => {
        if (!isAnswered(steps[current])) {
            return;
        }
        if (current < steps.length - 1) {
            show(current + 1);

            return;
        }
        track('quiz_completed');
        const form = document.getElementById('lead-form');
        form?.closest('section')?.scrollIntoView({ behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
        form?.querySelector('input:not([type=hidden]):not([tabindex="-1"])')?.focus({ preventScroll: true });
    });

    progress.classList.remove('hidden');
    nav.classList.remove('hidden');
    nav.classList.add('flex');
    show(0, false);

    return {
        /** Az első megválaszolatlan kérdés megmutatása; true, ha minden kész. */
        ensureComplete(message) {
            const missing = steps.findIndex((step) => !isAnswered(step));
            if (missing === -1) {
                return true;
            }
            quiz.scrollIntoView();
            show(missing);
            hint.textContent = message;

            return false;
        },
        clear() {
            saveAnswers({});
        },
    };
}

/**
 * A szerver által kiválasztott eredmény megjelenítése. Csak szövegként (textContent)
 * és ellenőrzött https-linkként kerül az oldalra; a döntés a szerveré.
 */
function showResult(section, result) {
    if (!section || !result || !result.title) {
        return false;
    }

    const slot = (root, name) => root.querySelector(`[data-r="${name}"]`);
    const fill = (root, name, value) => {
        const el = slot(root, name);
        if (!el) {
            return;
        }
        el.textContent = value || '';
        el.hidden = !value;
    };

    ['eyebrow', 'title', 'body'].forEach((name) => fill(section, name, result[name]));

    const list = slot(section, 'list');
    const template = slot(section, 'item');
    list.replaceChildren();
    (result.accommodations || []).forEach((item) => {
        const card = template.content.firstElementChild.cloneNode(true);
        ['name', 'capacity', 'summary', 'price_info', 'discounts'].forEach((name) => fill(card, name, item[name]));

        const image = slot(card, 'image');
        if (item.image && typeof item.image.src === 'string') {
            image.src = item.image.src;
            image.srcset = item.image.srcset || '';
            image.width = item.image.width;
            image.height = item.image.height;
            image.alt = item.image.alt || '';
        } else {
            image.remove();
        }

        const booking = slot(card, 'booking');
        if (typeof item.booking_url === 'string' && item.booking_url.startsWith('https://') && result.booking_label) {
            booking.href = item.booking_url;
            booking.textContent = result.booking_label;
            booking.addEventListener('click', () => track('offer_click', { accommodation: item.key }));
        } else {
            booking.parentElement.remove();
        }

        list.append(card);
    });
    fill(section, 'accommodations_title', list.children.length ? result.accommodations_title : '');
    list.hidden = !list.children.length;

    section.hidden = false;
    section.focus({ preventScroll: true });
    section.scrollIntoView({ behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth', block: 'start' });
    track('result_shown', { result: result.key });

    return true;
}

function setupForm(form, quiz) {
    const panel = form.closest('[data-form-panel]');
    const success = panel?.parentElement.querySelector('[data-form-success]');
    const general = form.querySelector('[data-form-error]');
    const submit = form.querySelector('[type=submit]');
    const submitLabel = submit.textContent;

    // UTM-paraméterek a hirdetési linkből (a statikus oldal nem látja őket).
    const params = new URLSearchParams(location.search);
    form.querySelectorAll('[data-utm]').forEach((input) => {
        input.value = (params.get(input.name) || '').slice(0, 100);
    });

    const clearErrors = () => {
        general.classList.add('hidden');
        general.textContent = '';
        form.querySelectorAll('[data-error-for]').forEach((el) => {
            el.classList.add('hidden');
            el.textContent = '';
        });
        form.querySelectorAll('[aria-invalid]').forEach((el) => el.removeAttribute('aria-invalid'));
    };

    const showErrors = (errors) => {
        const unplaced = [];
        Object.entries(errors).forEach(([key, messages]) => {
            const target = form.querySelector(`[data-error-for="${CSS.escape(key)}"]`);
            if (target) {
                target.textContent = messages[0];
                target.classList.remove('hidden');
                const input = form.querySelector(`[name="${CSS.escape(key)}"]`);
                input?.setAttribute('aria-invalid', 'true');
                input?.setAttribute('aria-describedby', target.id || '');
            } else {
                unplaced.push(messages[0]);
            }
        });
        if (unplaced.length) {
            general.textContent = unplaced.join(' ');
            general.classList.remove('hidden');
        }
        (form.querySelector('[aria-invalid]') || general).focus?.();
    };

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        clearErrors();

        if (quiz && !quiz.ensureComplete(form.dataset.quizIncomplete || '')) {
            return;
        }
        if (!form.reportValidity()) {
            return;
        }

        submit.disabled = true;
        submit.textContent = submit.dataset.sendingLabel;

        try {
            const response = await fetch(form.action, {
                method: 'POST',
                headers: { Accept: 'application/json' },
                body: new FormData(form),
            });

            if (response.ok) {
                const body = await response.json().catch(() => ({}));
                track('lead', { callback_request: form.elements.callback?.checked === true });
                quiz?.clear();
                panel.hidden = true;
                success.classList.remove('hidden');
                if (!showResult(document.querySelector('[data-result]'), body.result)) {
                    success.focus();
                }

                return;
            }

            const body = await response.json().catch(() => ({}));
            showErrors(body.errors || { _: [form.dataset.errorGeneric] });
        } catch {
            showErrors({ _: [form.dataset.errorNetwork] });
        } finally {
            submit.disabled = false;
            submit.textContent = submitLabel;
        }
    });
}

const quizElement = document.querySelector('[data-quiz]');
const quiz = quizElement ? setupQuiz(quizElement) : null;
const formElement = document.querySelector('[data-lead-form]');
if (formElement) {
    setupForm(formElement, quiz);
}
