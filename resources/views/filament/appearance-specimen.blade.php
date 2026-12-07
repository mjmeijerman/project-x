{{--
    The specimen sheet: one page that exercises every token in the role it actually has.

    Not a mock-up of a customer's site and not a second renderer - it is the shell's own
    stylesheet (`.vp`) and the shell's own components, with `x-theme-tokens` scoped to
    #appearance-preview so the draft never repaints the panel around it (ADR-0007).

    Two halves, and both matter. The swatch list names each token in the admin's language
    and says where it shows up, so "which one is the border" is a look rather than a
    guess. The page below shows the shapes the shell is made of - a header, a card, a
    button, a link, a table, a badge, a field, a row - in the mode being edited, so a
    colour that reads badly is visible before Save instead of after.

    Livewire re-renders this view on every live update, which is the whole mechanism:
    change a colour, look at the specimen. Nothing here is saved, and no event is
    dispatched, until the admin presses Save.
--}}
@php
    $mode = $mode ?? 'light';
    $label = $label ?? __('panel.mode.'.$mode);
    $colours = $tokens->variablesForMode($mode);
    // Token name => the custom property it lands in. They differ once: the surface token is
    // called `background` (the field label and the aggregate agree) and the property is
    // --vakproef-bg.
    $colourTokens = [
        'primary' => 'primary', 'secondary' => 'secondary', 'accent' => 'accent',
        'success' => 'success', 'warning' => 'warning', 'danger' => 'danger',
        'on-primary' => 'on-primary', 'background' => 'bg', 'surface' => 'surface',
        'text' => 'text', 'muted' => 'muted', 'border' => 'border',
    ];
@endphp

<div id="appearance-preview" class="vp" data-theme="{{ $mode }}">
    <x-theme-tokens :tokens="$tokens" :media="true" :scope="'#appearance-preview'" />

    {{-- The shell's own stylesheet, once per mode, however many specimens the page renders:
         the sheet is only a sheet if the rules that read the tokens are on the page too. Keyed
         by mode and not once for the page, because the panel renders both sheets in one render
         and pushes each into its own frame - an unkeyed once left the second frame with the
         token block and no rules, which is a dark preview that never shows dark (the operator's
         "hij doet het niet in dark mode"). --}}
    @once('specimen-shell-'.$mode)
        <x-shell.styles :tokens="$tokens" />
    @endonce

    <x-shell.header :brand="$tokens->brand" :logo-url="$logoUrl ?? null" :interactive="false" :mode="$mode" />

    <main class="specimen">
        {{-- The panel's page above this block already carries the screen's one h1; a
             preview of a page is a section of it, not a second page. The shape is the
             head's, which is what this block demonstrates. --}}
        <div class="page-head">
            <h2>{{ __('panel.specimen.title', ['mode' => $label]) }}</h2>
            <p class="lede">{{ __('panel.specimen.lede') }}</p>
        </div>

        {{-- 1. Every colour token, named, with the value it currently has. --}}
        <section class="specimen-section">
            <h2 class="specimen-heading">{{ __('panel.specimen.swatches') }}</h2>

            <ul class="specimen-swatches">
                @foreach ($colourTokens as $token => $property)
                    <li class="specimen-swatch">
                        <span class="specimen-chip specimen-chip--{{ $property }}" aria-hidden="true"></span>
                        <span class="specimen-name">{{ __('panel.colour.'.$token) }}</span>
                        <code class="specimen-value" data-specimen-value="{{ $property }}">{{ $colours['--vakproef-'.$property] }}</code>
                        <span class="specimen-where">{{ __('panel.colour.'.$token.'_where') }}</span>
                    </li>
                @endforeach
            </ul>
        </section>

        {{-- 2. The header: the surface, its border and the logo at the height token. --}}
        <section class="specimen-section">
            <h2 class="specimen-heading">{{ __('panel.specimen.header') }}</h2>
            <p class="specimen-shows">{{ __('panel.specimen.shows', ['tokens' => __('panel.colour.surface').' + '.__('panel.colour.border').' + '.__('panel.brand.logo_height')]) }}</p>
            <p class="note">{{ __('panel.specimen.header_help') }}</p>
        </section>

        {{-- 3. A card on the surface, with the radius applied to all of it at once. --}}
        <section class="specimen-section">
            <h2 class="specimen-heading">{{ __('panel.specimen.card') }}</h2>
            <p class="specimen-shows">{{ __('panel.specimen.shows', ['tokens' => __('panel.colour.surface').' + '.__('panel.colour.border').' + '.__('panel.shape.radius')]) }}</p>

            <section class="card">
                <h2>{{ __('panel.specimen.card_title') }}</h2>
                <p>{{ __('panel.specimen.paragraph') }}</p>
                <p class="meta">{{ __('panel.specimen.caption') }}</p>
                <x-shell.progress :done="2" :total="5" />
            </section>
        </section>

        {{-- 3b. A course card: the component a learner meets on their own dashboard, with
                the progress bar and the row it is made of. It carries the learner-side
                heading so the sheet shows the same words the site does. --}}
        <section class="specimen-section">
            <h2 class="specimen-heading">{{ __('trainee.courses.title') }}</h2>
            <p class="specimen-shows">{{ __('panel.specimen.shows', ['tokens' => __('panel.colour.surface').' + '.__('panel.colour.primary').' + '.__('panel.colour.muted')]) }}</p>

            <x-shell.course-card
                :title="__('panel.specimen.course_card')"
                :done="7"
                :total="20"
                :label="__('panel.specimen.course_card_lede')"
            />
        </section>

        {{-- 4. The two buttons: primary with its readable text, secondary outlined. --}}
        <section class="specimen-section">
            <h2 class="specimen-heading">{{ __('panel.specimen.buttons') }}</h2>
            <p class="specimen-shows">{{ __('panel.specimen.shows', ['tokens' => __('panel.colour.primary').' + '.__('panel.colour.on-primary').' + '.__('panel.colour.border')]) }}</p>

            <div class="actions">
                <x-shell.button type="button">{{ __('panel.specimen.primary_button') }}</x-shell.button>
                <x-shell.button type="button" variant="secondary">{{ __('panel.specimen.secondary_button') }}</x-shell.button>
            </div>
        </section>

        {{-- 5. A link and a table with a striped row: the two places a colour is read in
                passing rather than looked at. --}}
        <section class="specimen-section">
            <h2 class="specimen-heading">{{ __('panel.specimen.link_and_table') }}</h2>
            <p class="specimen-shows">{{ __('panel.specimen.shows', ['tokens' => __('panel.colour.primary').' + '.__('panel.colour.surface').' + '.__('panel.colour.border')]) }}</p>

            <p><a href="#appearance-preview">{{ __('panel.specimen.link') }}</a></p>

            <table class="specimen-table">
                <caption class="meta">{{ __('panel.specimen.table_caption') }}</caption>
                <thead>
                    <tr>
                        <th scope="col">{{ __('panel.specimen.table_column') }}</th>
                        <th scope="col">{{ __('panel.specimen.table_value') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td>{{ __('panel.specimen.table_row', ['number' => 1]) }}</td>
                        <td>{{ __('panel.specimen.table_done') }}</td>
                    </tr>
                    <tr>
                        <td>{{ __('panel.specimen.table_row', ['number' => 2]) }}</td>
                        <td>{{ __('panel.specimen.table_done') }}</td>
                    </tr>
                    <tr>
                        <td>{{ __('panel.specimen.table_row', ['number' => 3]) }}</td>
                        <td>{{ __('panel.specimen.table_open') }}</td>
                    </tr>
                </tbody>
            </table>
        </section>

        {{-- 6. Three badges and the three alert tones: success, warning, danger. --}}
        <section class="specimen-section">
            <h2 class="specimen-heading">{{ __('panel.specimen.states') }}</h2>
            <p class="specimen-shows">{{ __('panel.specimen.shows', ['tokens' => __('panel.colour.success').' + '.__('panel.colour.warning').' + '.__('panel.colour.danger')]) }}</p>

            <p class="specimen-badges">
                <span class="badge badge--success">{{ __('panel.specimen.badge_success') }}</span>
                <span class="badge badge--warning">{{ __('panel.specimen.badge_warning') }}</span>
                <span class="badge badge--danger">{{ __('panel.specimen.badge_danger') }}</span>
            </p>

            <x-shell.alert>{{ __('panel.specimen.alert_success') }}</x-shell.alert>
            <x-shell.alert tone="warning">{{ __('panel.specimen.alert_warning') }}</x-shell.alert>
            <x-shell.alert tone="error">{{ __('panel.specimen.alert_danger') }}</x-shell.alert>
        </section>

        {{-- 7. A field, with the focus ring drawn: the accent colour is the one token an
                admin only ever sees while typing, so it is shown rather than hidden. --}}
        <section class="specimen-section">
            <h2 class="specimen-heading">{{ __('panel.specimen.field') }}</h2>
            <p class="specimen-shows">{{ __('panel.specimen.shows', ['tokens' => __('panel.colour.border').' + '.__('panel.colour.text').' + '.__('panel.colour.accent')]) }}</p>

            <x-shell.field :label="__('panel.specimen.field_label')" name="specimen-email" type="email" value="anna@example.com" />
            {{-- x-shell.field does not merge extra attributes, so the ring is a wrapper:
                 its rule is `.vp .specimen-focus input` in the shell stylesheet. --}}
            <div class="specimen-focus">
                <x-shell.field :label="__('panel.specimen.field_focus_label')" name="specimen-focus" type="text" value="{{ __('panel.specimen.field_focus_value') }}" />
            </div>
        </section>

        {{-- 8. Rows: the density token at work. Three densities are three spacings. --}}
        <section class="specimen-section">
            <h2 class="specimen-heading">{{ __('panel.specimen.rows') }}</h2>
            <p class="specimen-shows">{{ __('panel.specimen.shows', ['tokens' => __('panel.shape.density')]) }} &middot; {{ __('panel.shape.density_'.$tokens->density) }}</p>

            <ol class="lessons">
                <li><span class="lesson-title">{{ __('panel.specimen.row_one') }}</span><span class="meta">{{ __('panel.specimen.row_done') }}</span></li>
                <li><span class="lesson-title">{{ __('panel.specimen.row_two') }}</span><span class="meta">{{ __('panel.specimen.row_open') }}</span></li>
            </ol>
        </section>

        {{-- 9. Code: a lesson may hold a fenced block or an inline word, and both have to
                survive every palette. Rendered through the same Markdown class a lesson
                goes through, so the sheet shows what a reader will actually see. --}}
        <section class="specimen-section">
            <h2 class="specimen-heading">{{ __('panel.specimen.code') }}</h2>
            <p class="specimen-shows">{{ __('panel.specimen.code_help') }}</p>

            <p>{{ __('panel.specimen.code_sample') }}</p>
            {!! \App\Support\Markdown::html("```php\n\$certificate = \$course->issue(\$learner);\n```") !!}
            <p>{{ __('panel.specimen.code_inline') }} <code>{{ 'composer test' }}</code></p>
        </section>

        {{-- 10. The type: the font stack, at the sizes the shell uses. --}}
        <section class="specimen-section">
            <h2 class="specimen-heading">{{ __('panel.specimen.type') }}</h2>
            <p class="specimen-shows">{{ __('panel.specimen.shows', ['tokens' => __('panel.shape.font').' + '.__('panel.colour.text').' + '.__('panel.colour.muted')]) }}</p>

            <p class="specimen-type-display">{{ __('panel.specimen.type_display') }}</p>
            <p>{{ __('panel.specimen.type_body') }}</p>
            <p class="meta">{{ __('panel.specimen.type_meta') }}</p>
        </section>
    </main>
</div>
