@extends('layouts.learner')

@section('title', __('trainee.invitation.problem.title'))

@section('content')
    <h1>{{ __('trainee.invitation.problem.title') }}</h1>
    <p class="lede">{{ $message }}</p>

    <div class="card">
        <form method="POST" action="{{ route('trainee.invitation.resend') }}">
            @csrf

            <div class="field">
                <label for="email">{{ __('trainee.invitation.email') }}</label>
                <input id="email" type="email" name="email" value="{{ old('email', $email) }}" autocomplete="email" required>
            </div>

            <button class="primary" type="submit">{{ __('trainee.invitation.resend') }}</button>
        </form>
    </div>
@endsection
