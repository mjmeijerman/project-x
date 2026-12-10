{{--
    The front door: one promise, one action, and the proof that the promise is true.

    The page this replaces offered two doors, and the first one ("Naar mijn cursussen") was
    a link to a page that answers 302 to /login for anybody who is not signed in - the
    operator's "een link naar de stoomcursus die dan om login vraagt slaat nergens op". Every
    anchor below is public: the primary action opens the invitation page, the secondary line
    is the sign-in form itself, and a course card is a title with the sentence that says how
    a visitor gets in, not a link that ends at a door they cannot open.

    No `interactive` switch: the panel's appearance preview renders the shell's header, not
    this block, so the two dead branches that used to sit here were a preview that never
    happened. One page, one set of links.

    Everything a person reads comes from lang/ (NoLiteralCopyTest), and the brand, the logo
    and the colours come from this instance's tokens: a second customer sees their own mark
    in the header and their own brand on the sample certificate.
--}}
@props(['brand', 'courses' => []])

<main id="main" tabindex="-1" class="landing">
    {{-- 1. The promise, and the one thing a stranger can do about it. --}}
    <section class="landing-hero">
        {{-- No logo and no second brand line: the header above already carries the
             instance's mark and name, and a visitor who sees it twice reads two pages. --}}
        {{-- The instance's own line, in the place a customer's override reaches
             (INSTANCE_TRANSLATION_OVERRIDES in the deployment's environment, seeded by
             InstanceSeeder; the panel edits the same key afterwards). --}}
        <p class="tagline">{{ __('app.tagline') }}</p>
        <h1>{{ __('catalog.landing.promise') }}</h1>
        <p class="lede">{{ __('catalog.landing.lede') }}</p>

        <div class="actions">
            <x-shell.button :href="route('trainee.invitation.request')">{{ __('trainee.invitation.request.title') }}</x-shell.button>
        </div>

        <p class="note">{{ __('catalog.landing.cta_help') }}</p>
        <p class="meta">{{ __('trainee.login.have_account') }} <a href="{{ route('login') }}">{{ __('app.door_login') }}</a></p>
    </section>

    {{-- 2. The demo, said once and said early: an employer who is not here for a course but
         for an environment of their own walks past this band before anything else, instead
         of finding one sentence in a footnote under the courses. It is a band of its own
         with a heading, one sentence and one mail action - not a second hero: the primary
         action above stays the only filled button on the page.

         Label, heading, sentence, action and address are five translation keys, so a
         translator sees the whole invitation and no view spells the mailto out. The
         address is a key of its own for the same reason.

         The background is this instance's surface tinted with its own primary (see
         `.landing-demo` in shell/styles.blade.php): brand-coloured for a customer whose
         brand is not this one, dark in dark mode, and no colour written here. --}}
    <section class="landing-demo" aria-labelledby="landing-demo-heading">
        <p class="landing-demo-label">{{ __('catalog.landing.demo.label') }}</p>
        <h2 id="landing-demo-heading">{{ __('catalog.landing.demo.heading') }}</h2>
        <p class="landing-demo-body">{{ __('catalog.landing.demo.body') }}</p>
        <a class="button button--secondary" href="mailto:{{ __('catalog.landing.demo.email') }}">{{ __('catalog.landing.demo.action') }}</a>
    </section>

    {{-- 3. What a learner and an administrator actually get. Every claim is a screen in
         this build: a check per lesson, an exam that opens after the lessons, a certificate
         with a number, expiry and a public verification page, and a panel that writes all
         of it. Nothing about a PDF, because there is no PDF. --}}
    <section class="landing-block">
        <h2>{{ __('catalog.landing.proof_title') }}</h2>

        <div class="grid">
            <div class="card">
                <h3>{{ __('catalog.landing.proof.learner_title') }}</h3>
                <ul>
                    <li>{{ __('catalog.landing.proof.lessons') }}</li>
                    <li>{{ __('catalog.landing.proof.exam') }}</li>
                    <li>{{ __('catalog.landing.proof.certificate') }}</li>
                </ul>
            </div>

            <div class="card">
                <h3>{{ __('catalog.landing.proof.admin_title') }}</h3>
                <ul>
                    <li>{{ __('catalog.landing.proof.courses') }}</li>
                    <li>{{ __('catalog.landing.proof.invitations') }}</li>
                    <li>{{ __('catalog.landing.proof.certificates') }}</li>
                </ul>
            </div>
        </div>
    </section>

    {{-- 4. The certificate is the hook, and it is this instance's certificate: the mark,
         the brand and every colour are the tokens the panel edits. --}}
    <x-shell.certificate-sample :brand="$brand" />

    {{-- 5. How it works: an invitation, the lessons, the certificate. --}}
    <section class="landing-block">
        <h2>{{ __('app.steps_title') }}</h2>
        <ol class="steps">
            <li>{{ __('app.steps.invitation') }}</li>
            <li>{{ __('app.steps.learn') }}</li>
            <li>{{ __('app.steps.certificate') }}</li>
        </ol>
    </section>

    {{-- 6. What is published, honestly: a title, and how a visitor gets in. Never a link to
         a course, because a visitor has no seat yet and the course page would answer with a
         sign-in wall. --}}
    <section class="landing-block">
        <h2>{{ __('app.courses_title') }}</h2>

        @if ($courses === [])
            <p class="note">{{ __('app.courses_empty') }}</p>
        @else
            <p class="note">{{ __('catalog.landing.courses_note') }}</p>

            <ul class="course-list">
                @foreach ($courses as $course)
                    <li>
                        <span class="course-title">{{ $course->title }}</span>
                        <span class="course-access">{{ __('catalog.landing.course_invite_only') }}</span>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    {{-- 7. The footer: who this is, how to reach them, and the administrator's door as one
         quiet line. The language and palette switches are in the header, where every other
         page keeps them. --}}
    <footer class="shell-footer">
        <p>{{ __('catalog.landing.footer_contact') }}</p>
        <p>
            {{ $brand }} &middot;
            <a href="{{ url('/admin') }}">{{ __('app.staff') }}</a>
        </p>
        {{-- The same quiet credit the learner and account shells carry: the landing page is
             a visitor's only page, and who built the product is part of what it says. --}}
        <x-shell.credit />
    </footer>
</main>
