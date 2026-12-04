@extends('layouts.learner')

@section('title', __('two_factor.enrol.email_title'))

@section('content')
    <x-shell.head :title="__('two_factor.enrol.email_title')" :lede="__('two_factor.enrol.email_lede', ['email' => $email])" />

    @if (session('status'))
        <x-shell.alert>{{ session('status') }}</x-shell.alert>
    @endif

    @if ($errors->any())
        <x-shell.alert tone="error">{{ $errors->first() }}</x-shell.alert>
    @endif

    <div class="card">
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

    <form method="POST" action="{{ route('two_factor.enrol.email') }}">
        @csrf
        <p class="note">
            {{ __('two_factor.challenge.no_mail') }}
            <button type="submit" class="linkish">{{ __('two_factor.challenge.resend') }}</button>
        </p>
    </form>

    <p class="note"><a href="{{ route('two_factor.enrol.choose') }}">{{ __('two_factor.enrol.back') }}</a></p>
@endsection
