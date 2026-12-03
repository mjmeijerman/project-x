@extends('layouts.learner')

@section('title', __('trainee.login.title'))

@section('content')
    <x-shell.head :title="__('trainee.login.title')" :lede="__('trainee.login.explain')" />

    @if ($errors->any())
        <x-shell.alert tone="error">{{ $errors->first() }}</x-shell.alert>
    @endif

    <div class="card">
        <form method="POST" action="{{ route('login') }}">
            @csrf

            <x-shell.field :label="__('trainee.login.email')" name="email" type="email" :value="old('email')" autocomplete="email" required autofocus />
            <x-shell.field :label="__('trainee.login.password')" name="password" type="password" autocomplete="current-password" required reveal />

            <div class="card-actions">
                <x-shell.button>{{ __('trainee.login.submit') }}</x-shell.button>
            </div>
        </form>
    </div>

    <p class="note"><a href="{{ route('password.request.show') }}">{{ __('admin.reset.title') }}</a></p>

    <p class="note">{{ __('trainee.login.no_account') }}</p>
@endsection
