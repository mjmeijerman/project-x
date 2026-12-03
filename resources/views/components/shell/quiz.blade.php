{{--
    Questions, one at a time, with the way through them visible.

    Without javascript every question is on the page and the submit button is at the
    end - which is what the page used to be. With javascript the same markup becomes a
    stepper: one question, "question 2 of 5" above it, a bar that moves, and one primary
    button (the submit) that only appears on the last question. Nothing is fetched and
    no answer leaves the browser until the form is submitted, so the quiz is still a
    single write: the one the controller already accepted.

    The answers stay radio buttons with the same names as before: this is a view of the
    form, not a second form.
--}}
@props(['questions', 'action', 'submit', 'intro' => null, 'variant' => 'primary'])

@php($total = count($questions))

<form method="POST" action="{{ $action }}" class="quiz" data-quiz data-total="{{ $total }}">
    @csrf

    @if ($intro !== null)
        <p class="meta">{{ $intro }}</p>
    @endif

    <div class="quiz-progress">
        <p
            class="meta"
            data-quiz-progress
            data-template="{{ __('trainee.quiz.step', ['current' => '__CURRENT__', 'total' => $total]) }}"
            aria-live="polite"
        >{{ __('trainee.quiz.step', ['current' => 1, 'total' => $total]) }}</p>
        <div class="progress" role="progressbar" aria-valuemin="1" aria-valuemax="{{ $total }}" aria-valuenow="1">
            <span style="width: {{ $total === 0 ? 0 : (int) round(100 / $total) }}%"></span>
        </div>
    </div>

    @foreach ($questions as $index => $question)
        <fieldset class="question" data-quiz-step="{{ $index + 1 }}">
            <legend>{{ $question->position }}. {{ $question->prompt }}</legend>

            @foreach ($question->options as $option)
                <label class="option">
                    <input type="radio" name="answers[{{ $question->id }}]" value="{{ $option->id }}" required>
                    {{ $option->label }}
                </label>
            @endforeach
        </fieldset>
    @endforeach

    <div class="actions quiz-actions" data-quiz-nav hidden>
        <x-shell.button variant="secondary" type="button" data-quiz-previous hidden>{{ __('trainee.quiz.previous') }}</x-shell.button>
        <x-shell.button variant="secondary" type="button" data-quiz-next>{{ __('trainee.quiz.next') }}</x-shell.button>
    </div>

    <div class="actions quiz-submit">
        <x-shell.button type="submit" :variant="$variant">{{ $submit }}</x-shell.button>
    </div>
</form>

<script>
    // Progressive enhancement only: with javascript off, no step is hidden and the
    // submit button is where the reader expects it. The colours come from the tokens,
    // so this script never names one.
    (() => {
        const form = document.currentScript?.previousElementSibling;

        if (!(form instanceof HTMLFormElement) || !form.matches('[data-quiz]')) {
            return;
        }

        const steps = Array.from(form.querySelectorAll('[data-quiz-step]'));
        const nav = form.querySelector('[data-quiz-nav]');
        const previous = form.querySelector('[data-quiz-previous]');
        const next = form.querySelector('[data-quiz-next]');
        const submit = form.querySelector('.quiz-submit');
        const label = form.querySelector('[data-quiz-progress]');
        const bar = form.querySelector('[role="progressbar"]');
        const fill = bar?.querySelector('span');

        if (steps.length < 2 || !nav || !previous || !next || !submit || !label || !fill) {
            return;
        }

        let current = 0;

        const answered = (step) => Array.from(step.querySelectorAll('input[type="radio"]')).some((input) => input.checked);

        const show = (index) => {
            current = Math.max(0, Math.min(steps.length - 1, index));

            steps.forEach((step, position) => {
                step.hidden = position !== current;
            });

            nav.hidden = false;
            previous.hidden = current === 0;
            next.hidden = current === steps.length - 1;
            submit.hidden = current !== steps.length - 1;

            label.textContent = (label.dataset.template ?? '').replace('__CURRENT__', String(current + 1));

            bar.setAttribute('aria-valuenow', String(current + 1));
            fill.style.width = `${Math.round(((current + 1) / steps.length) * 100)}%`;

            const heading = steps[current].querySelector('legend');
            heading?.setAttribute('tabindex', '-1');
            heading?.focus({ preventScroll: true });
            steps[current].scrollIntoView({ block: 'nearest' });
        };

        next.addEventListener('click', () => {
            if (!answered(steps[current])) {
                steps[current].querySelector('input[type="radio"]')?.focus();
                return;
            }

            show(current + 1);
        });

        previous.addEventListener('click', () => show(current - 1));

        show(0);
    })();
</script>
