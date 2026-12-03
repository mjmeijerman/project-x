{{--
    The preview: the real shell, rendered from the draft.

    Not a mock-up and not a second renderer - this is `x-shell.*`, the same components
    the landing page, the learner pages and the certificate use, with `x-theme-tokens`
    scoped to #appearance-preview so the draft never repaints the panel around it.

    Livewire re-renders this view on every live update, which is the whole mechanism:
    change a colour, look at the page. Nothing here is saved, and no event is
    dispatched, until the admin presses Save.

    `interactive` is false in the preferences: a preview inside a form must not contain
    a second form, and a preview must not do anything when clicked.
--}}
@php
    $mode = $mode ?? 'light';
@endphp

<div id="appearance-preview" class="vp" data-theme="{{ $mode }}">
    <x-theme-tokens :tokens="$tokens" :media="true" :scope="'#appearance-preview'" />

    <x-shell.header :brand="$tokens->brand" :logo-url="$logoUrl ?? null" :interactive="false" :mode="$mode" />

    <x-shell.landing
        :brand="$tokens->brand"
        :logo-url="$logoUrl ?? null"
        :interactive="false"
        :mode="$mode"
    />

    <main>
        <h1>{{ __('trainee.courses.title') }}</h1>
        <p class="lede">{{ __('trainee.shell.greeting', ['name' => __('panel.appearance.preview')]) }}</p>

        <x-shell.course-card
            :title="__('catalog.title')"
            :done="2"
            :total="5"
            href="#"
            :open="__('trainee.courses.open')"
        />

        <div class="card">
            <h2>{{ __('trainee.login.title') }}</h2>
            <x-shell.field :label="__('trainee.login.email')" name="preview-email" type="email" value="anna@example.com" />
            <x-shell.field :label="__('trainee.login.password')" name="preview-password" type="password" />
            <button class="primary" type="button">{{ __('trainee.login.submit') }}</button>
        </div>

        <p class="alert">{{ __('trainee.courses.completed') }}</p>
        <p class="alert error">{{ __('trainee.quiz.incorrect') }}</p>

        <x-shell.certificate
            :brand="$tokens->brand"
            :learner="__('panel.appearance.preview')"
            :course="__('catalog.title')"
            number="VP-2026-000123"
            :issued="now()->locale(app()->getLocale())->translatedFormat('j F Y')"
        />
    </main>
</div>
