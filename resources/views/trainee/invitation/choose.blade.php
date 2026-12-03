@extends('layouts.learner')

@section('title', __('trainee.invitation.title'))

@section('content')
    <h1>{{ __('trainee.invitation.title') }}</h1>
    <p class="lede">{{ __('trainee.invitation.explain', ['name' => $invitation->name]) }}</p>

    @if ($errors->any())
        <p class="alert error">{{ $errors->first() }}</p>
    @endif

    <div class="card">
        <form method="POST" action="{{ route('trainee.invitation.accept', ['token' => request()->route('token')]) }}">
            @csrf

            <div class="field">
                <label for="password">{{ __('trainee.invitation.password') }}</label>
                <input id="password" type="password" name="password" autocomplete="new-password" required autofocus>
            </div>

            <div class="field">
                <label for="password_confirmation">{{ __('trainee.invitation.confirmation') }}</label>
                <input id="password_confirmation" type="password" name="password_confirmation" autocomplete="new-password" required>
            </div>

            <button class="primary" type="submit">{{ __('trainee.invitation.submit') }}</button>
        </form>
    </div>
@endsection
