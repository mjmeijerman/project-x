{{--
    Every question on one page, and one button to check the answers.

    There is no stepper any more: a question that is hidden cannot be answered, and a
    required radio inside a hidden step blocks the form without saying why. Every
    fieldset below is visible and every radio is a real one, so the browser can point
    at the question the learner skipped.

    The button is in the markup, because the page has to work without javascript.
    With javascript it stays out of sight until every question has an answer, and the
    line above it says how many are still open (aria-live, so a screen reader hears it
    move). The sentence the browser shows comes from the same shipped string the server
    would answer with: `data-missing-template` is that sentence with the position left
    as a placeholder, so there is one copy of the copy.

    The count line is a plural, so it ships twice - one question and every other number -
    and the browser picks the form that matches what is left. `:count` is handed to the
    translator as the placeholder itself, so each shipped form arrives with a hole in it
    for the browser to fill.
--}}
@props(['questions', 'action', 'submit', 'intro' => null, 'variant' => 'primary'])

@php($total = count($questions))

<form
    method="POST"
    action="{{ $action }}"
    class="quiz"
    data-quiz
    data-total="{{ $total }}"
    data-missing-template="{{ __('errors.answer_incomplete', ['question' => '__QUESTION__']) }}"
    data-answered-template="{{ __('trainee.quiz.answered', ['answered' => '__ANSWERED__', 'total' => $total]) }}"
    data-remaining-one-template="{{ trans_choice('trainee.quiz.remaining', 1, ['count' => '__COUNT__']) }}"
    data-remaining-template="{{ trans_choice('trainee.quiz.remaining', 2, ['count' => '__COUNT__']) }}"
>
    @csrf

    @if ($intro !== null)
        <p class="meta">{{ $intro }}</p>
    @endif

    <div class="quiz-progress">
        <p class="meta" data-quiz-answered aria-live="off">{{ __('trainee.quiz.answered', ['answered' => 0, 'total' => $total]) }}</p>
        <div class="progress" role="progressbar" aria-valuemin="0" aria-valuemax="{{ $total }}" aria-valuenow="0">
            <span style="width: 0"></span>
        </div>
    </div>

    @foreach ($questions as $index => $question)
        <fieldset class="question" id="vraag-{{ $index + 1 }}" data-quiz-question="{{ $index + 1 }}">
            <legend>{{ $question->position }}. {{ $question->prompt }}</legend>

            @foreach ($question->options as $option)
                <label class="option">
                    <input type="radio" name="answers[{{ $question->id }}]" value="{{ $option->id }}" required>
                    {{ $option->label }}
                </label>
            @endforeach
        </fieldset>
    @endforeach

    <p class="alert error" role="alert" data-quiz-error hidden></p>

    <div class="quiz-submit" data-quiz-submit>
        <p class="meta" data-quiz-remaining aria-live="polite">{{ trans_choice('trainee.quiz.remaining', $total) }}</p>
        <x-shell.button type="submit" :variant="$variant">{{ $submit }}</x-shell.button>
    </div>
</form>

<script>
    // Progressive enhancement only. Without javascript the button is visible and the
    // browser's own required-radio check does the blocking; with it, the button is out
    // of the way until the last answer is given, and a submit with a gap gets the same
    // sentence the server would answer with.
    (() => {
        const form = document.currentScript?.previousElementSibling;

        if (!(form instanceof HTMLFormElement) || !form.matches('[data-quiz]')) {
            return;
        }

        const questions = Array.from(form.querySelectorAll('[data-quiz-question]'));
        const answered = form.querySelector('[data-quiz-answered]');
        const bar = form.querySelector('[role="progressbar"]');
        const fillBar = bar?.querySelector('span');
        const remaining = form.querySelector('[data-quiz-remaining]');
        const submitSlot = form.querySelector('[data-quiz-submit]');
        const error = form.querySelector('[data-quiz-error]');

        if (questions.length === 0 || !answered || !bar || !fillBar || !remaining || !submitSlot || !error) {
            return;
        }

        const fill = (template, name, value) => (template ?? '').replace(`__${name}__`, String(value));

        const filled = (question) => Array.from(question.querySelectorAll('input[type="radio"]')).some((input) => input.checked);

        const firstOpen = () => questions.findIndex((question) => !filled(question));

        const refresh = () => {
            const open = firstOpen();
            const done = questions.filter(filled).length;
            const button = submitSlot.querySelector('button');

            answered.textContent = fill(form.dataset.answeredTemplate, 'ANSWERED', done);
            bar.setAttribute('aria-valuenow', String(done));
            fillBar.style.width = `${Math.round((done / questions.length) * 100)}%`;

            // No answers left: the button is the only thing in the slot.
            const left = questions.length - done;
            remaining.hidden = open === -1;
            remaining.textContent = fill(
                left === 1 ? form.dataset.remainingOneTemplate : form.dataset.remainingTemplate,
                'COUNT',
                left,
            );
            button?.toggleAttribute('hidden', open !== -1);

            if (open === -1) {
                error.hidden = true;
            }

            return open;
        };

        form.addEventListener('change', refresh);

        form.addEventListener('submit', (event) => {
            const open = firstOpen();

            if (open === -1) {
                return;
            }

            event.preventDefault();

            error.textContent = (form.dataset.missingTemplate ?? '').replace('__QUESTION__', String(open + 1));
            error.hidden = false;

            questions[open].scrollIntoView({ block: 'center' });
            questions[open].querySelector('input[type="radio"]')?.focus({ preventScroll: true });
        });

        refresh();
    })();
</script>
