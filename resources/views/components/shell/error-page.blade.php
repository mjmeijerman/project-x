{{--
    A page that is not a page: 404 and 403.

    The two views differ only in their words, so the block is shared. It carries the way
    back - the front page, and the sign-in form for somebody who expected to be inside
    already - because an error page with no exit is the operator's second complaint.

    Sharing the shell's header and stylesheet is deliberate: a visitor who mistypes an
    address sees the instance's own mark and palette, not a bare Laravel page.

    The status code stays on the page, in small type above the sentence: it is the one word
    a person can repeat to their administrator, and a page that is "not found" without
    saying so is a page nobody can report.
--}}
@props(['status', 'title', 'explain'])

<main id="main" tabindex="-1" class="narrow">
    <div class="card">
        <p class="label status">{{ $status }}</p>
        <h1>{{ $title }}</h1>
        <p class="lede">{{ $explain }}</p>

        <div class="actions">
            <x-shell.button :href="route('home')">{{ __('catalog.landing.page_back') }}</x-shell.button>
        </div>

        <p class="meta">
            {{ __('trainee.login.have_account') }}
            <a href="{{ route('login') }}">{{ __('app.door_login') }}</a>
        </p>
    </div>
</main>
