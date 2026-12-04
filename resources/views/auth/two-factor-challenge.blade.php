@extends('layouts.learner')

@section('title', __('two_factor.challenge.title'))

@section('content')
    <x-shell.head
        :title="__('two_factor.challenge.title')"
        :lede="$method === \Vakproef\Shared\Domain\Account\TwoFactorMethod::Email ? __('two_factor.challenge.lede_email', ['email' => $email]) : __('two_factor.challenge.lede_app')"
    />

    @if (session('status'))
        <x-shell.alert>{{ session('status') }}</x-shell.alert>
    @endif

    @if ($mailWarns ?? false)
        <x-shell.alert tone="error">{{ __('two_factor.challenge.resend_limit') }}</x-shell.alert>
    @endif

    @if ($errors->any())
        <x-shell.alert tone="error">{{ $errors->first() }}</x-shell.alert>
    @endif

    <div class="card">
        <form method="POST" action="{{ route('two_factor.verify') }}">
            @csrf

            <x-shell.field
                :label="__('two_factor.challenge.code')"
                name="code"
                type="text"
                autocomplete="one-time-code"
                required
                autofocus
                :help="__('two_factor.challenge.code_help')"
            />

            <div class="card-actions">
                <x-shell.button>{{ __('two_factor.challenge.submit') }}</x-shell.button>
            </div>
        </form>
    </div>

    @if ($method === \Vakproef\Shared\Domain\Account\TwoFactorMethod::Email)
        <form method="POST" action="{{ route('two_factor.resend') }}">
            @csrf
            <p class="note">
                {{ __('two_factor.challenge.no_mail') }}
                <button type="submit" class="linkish">{{ __('two_factor.challenge.resend') }}</button>
            </p>
        </form>
    @endif

    <p class="note"><a href="{{ route('two_factor.recovery') }}">{{ __('two_factor.recovery.link') }}</a></p>
@endsection
