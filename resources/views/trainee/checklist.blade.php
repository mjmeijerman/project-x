{{--
    The checklist of one lesson, as the learner works through it.

    A task item in the body (`- [ ] tekst`) used to reach the screen as a read-only box,
    because the markdown belongs to the author and a tick belongs to one learner. These
    are the same items, rendered as what they are: one form per item, one real checkbox,
    and a submit. Without javascript the round trip works - tick, press Bewaren, land on
    the page with the tick in place - and nothing here depends on a script being loaded.

    The group is a fieldset with the lesson's title as its legend, every checkbox takes its
    accessible name from its own text, and the hit area is the label, not the 13 pixels of
    the box.
--}}
@php($items = $checklist->items)

@if ($items !== [])
    <fieldset class="checklist">
        <legend>{{ $legend }}</legend>
        <p class="meta">{{ __('lesson_checklist.hint') }}</p>
        <ul>
            @foreach ($items as $item)
                <li>
                    <form method="POST" action="{{ route('learner.checklist.toggle', ['course' => $course->courseId, 'lesson' => $lesson->position, 'item' => $item->key]) }}">
                        @csrf
                        <label for="checklist-{{ $lesson->lessonId }}-{{ $loop->index }}">
                            <input
                                type="checkbox"
                                id="checklist-{{ $lesson->lessonId }}-{{ $loop->index }}"
                                name="checked"
                                value="1"
                                @checked($item->checked)
                            >
                            <span>{{ \App\Support\Markdown::plainText($item->text) }}</span>
                        </label>
                        <button type="submit" class="button button--secondary">{{ __('lesson_checklist.save') }}</button>
                    </form>
                </li>
            @endforeach
        </ul>
    </fieldset>
@endif
