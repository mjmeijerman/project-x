@extends('layouts.learner')

@section('title', __('trainee.certificates.title'))

@section('content')
    <x-shell.head :title="__('trainee.certificates.title')" />

    @if ($certificates === [])
        <p class="empty">{{ __('trainee.certificates.empty') }}</p>
    @else
        <div class="grid">
            @foreach ($certificates as $certificate)
                <section class="card{{ $loop->first ? ' current' : '' }}">
                    <div class="card-head">
                        <h2>{{ $certificate->courseTitle ?? '' }}</h2>

                        @if ($certificate->isRevoked())
                            <span class="done">{{ __('trainee.certificates.revoked') }}</span>
                        @endif
                    </div>

                    <p class="meta">{{ __('trainee.certificates.number') }}: {{ $certificate->number }}</p>
                    <p class="meta">{{ __('trainee.certificates.issued') }}: {{ \Illuminate\Support\Carbon::parse($certificate->issuedAt)->locale(app()->getLocale())->translatedFormat('j F Y') }}</p>

                    {{-- A new tab on purpose: the certificate is what the trainee shows to
                         somebody else, and the list behind it is where they came from. The
                         arrow says so before the click, and the title says it in words. --}}
                    <div class="card-actions">
                        <x-shell.button
                            :href="route('certificates.show', ['number' => $certificate->number])"
                            :variant="$loop->first ? 'primary' : 'secondary'"
                            target="_blank"
                            rel="noopener noreferrer"
                            :title="__('trainee.certificates.new_tab')"
                        >{{ __('trainee.certificates.check') }} <span class="external" aria-hidden="true">↗</span></x-shell.button>
                    </div>
                </section>
            @endforeach
        </div>
    @endif
@endsection
