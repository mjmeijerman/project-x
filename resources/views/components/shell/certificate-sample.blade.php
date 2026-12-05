{{--
    The shape of a certificate, on the front door.

    Not a screenshot and not the real thing: `<x-shell.certificate>` renders a whole page -
    its own `<main>`, the print rules, the revocation notice - and nesting that inside the
    landing page's `<main>` would give a document two mains. So this is the same design said
    in less space, from the same tokens: the mark, the brand, the certificate's own labels
    and its number, so an instance that saves a new primary colour sees the sample move with
    the rest of the page.

    The reference is words from lang/ and it is not in the register, and the block says so
    in the line underneath. Nothing here links to the verification page: a sample number
    would answer "not found", which is a worse door than none.
--}}
@props(['brand'])

<section class="landing-block">
    <h2>{{ __('certification.sample.title') }}</h2>

    <div class="sample-certificate">
        <div class="sample-head">
            <div>
                {{-- The brand rule the certificate itself carries: a coloured short rule and
                     the name, so the sample reads as this instance's document. --}}
                <p class="certificate-mark">{{ $brand }}</p>
            </div>

            <span class="badge badge--secondary">{{ __('certification.sample.badge') }}</span>
        </div>

        <dl class="sample-fields">
            <div>
                <dt class="label">{{ __('certification.holder') }}</dt>
                <dd>{{ __('certification.sample.holder') }}</dd>
            </div>
            <div>
                <dt class="label">{{ __('certification.course') }}</dt>
                <dd>{{ __('certification.sample.course') }}</dd>
            </div>
            <div>
                <dt class="label">{{ __('certification.issued') }}</dt>
                <dd>{{ __('certification.sample.issued') }}</dd>
            </div>
        </dl>

        {{-- The number gets its own line: a reference is read in one glance, and the real
             certificate prints it large. --}}
        <p class="sample-number">
            <span class="label">{{ __('certification.number') }}</span>
            <span class="number">{{ __('certification.sample.number') }}</span>
        </p>
    </div>

    <p class="note">{{ __('certification.sample.note') }}</p>
</section>
