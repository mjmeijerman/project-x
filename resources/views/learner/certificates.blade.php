@extends('layouts.learner')

@section('title', __('trainee.certificates.title'))

@section('content')
    <h1>{{ __('trainee.certificates.title') }}</h1>

    @if ($certificates === [])
        <p class="empty">{{ __('trainee.certificates.empty') }}</p>
    @else
        @foreach ($certificates as $certificate)
            <div class="card">
                <h2>{{ $certificate->courseTitle ?? '' }}</h2>
                <p class="meta">{{ __('trainee.certificates.number') }}: {{ $certificate->number }}</p>
                <p class="meta">{{ __('trainee.certificates.issued') }}: {{ \Illuminate\Support\Carbon::parse($certificate->issuedAt)->locale(app()->getLocale())->translatedFormat('j F Y') }}</p>

                @if ($certificate->isRevoked())
                    <p class="alert error">{{ __('trainee.certificates.revoked') }}</p>
                @endif

                <a href="{{ route('certificates.show', ['number' => $certificate->number]) }}">{{ __('trainee.certificates.check') }}</a>
            </div>
        @endforeach
    @endif
@endsection
