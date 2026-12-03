@extends('layouts.learner')

@section('title', __('trainee.login.title'))

@section('content')
    <h1>{{ __('trainee.login.title') }}</h1>
    <p class="lede">{{ __('trainee.login.explain') }}</p>

    @if ($errors->any())
        <p class="alert error">{{ $errors->first() }}</p>
    @endif

    <div class="card">
        <form method="POST" action="{{ route('login') }}">
            @csrf

            <div class="field">
                <label for="email">{{ __('trainee.login.email') }}</label>
                <input id="email" type="email" name="email" value="{{ old('email') }}" autocomplete="email" required autofocus>
            </div>

            <div class="field">
                <label for="password">{{ __('trainee.login.password') }}</label>
                <input id="password" type="password" name="password" autocomplete="current-password" required>
            </div>

            <button class="primary" type="submit">{{ __('trainee.login.submit') }}</button>
        </form>
    </div>

    <p class="note">{{ __('trainee.login.no_account') }}</p>
@endsection
