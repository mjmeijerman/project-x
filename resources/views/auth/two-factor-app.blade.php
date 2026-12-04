@extends('layouts.learner')

@section('title', __('two_factor.enrol.app_title'))

@section('content')
    <x-shell.head :title="__('two_factor.enrol.app_title')" :lede="__('two_factor.enrol.app_lede')" />

    @if ($errors->any())
        <x-shell.alert tone="error">{{ $errors->first() }}</x-shell.alert>
    @endif

    <div class="card">
        <img
            src="{{ route('two_factor.enrol.qr') }}"
            alt="{{ __('two_factor.enrol.qr_alt') }}"
            width="240"
            height="240"
            class="qr"
        >

        <p class="note">{{ __('two_factor.enrol.manual') }}</p>
        {{-- The key as an attribute, not only as text: a browser test reads it here and
             computes its own code, so the journey never has to scrape a page. --}}
        <p class="secret" data-two-factor-key="{{ $secret }}"><code>{{ $secret }}</code></p>

        <form method="POST" action="{{ route('two_factor.enrol.confirm') }}">
            @csrf

            <x-shell.field
                :label="__('two_factor.enrol.code')"
                name="code"
                type="text"
                autocomplete="one-time-code"
                required
                autofocus
            />

            <div class="card-actions">
                <x-shell.button>{{ __('two_factor.enrol.confirm') }}</x-shell.button>
            </div>
        </form>
    </div>

    <p class="note"><a href="{{ route('two_factor.enrol.choose') }}">{{ __('two_factor.enrol.back') }}</a></p>
@endsection
