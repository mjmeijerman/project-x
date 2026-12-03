@extends('layouts.learner')

@section('title', __('trainee.invitation.title'))

@section('content')
    <x-shell.head
        :title="__('trainee.invitation.title')"
        :lede="__('trainee.invitation.explain', ['name' => $invitation->name])"
    />

    @if ($errors->any())
        <x-shell.alert tone="error">{{ $errors->first() }}</x-shell.alert>
    @endif

    <div class="card">
        <form method="POST" action="{{ route('trainee.invitation.accept', ['token' => request()->route('token')]) }}">
            @csrf

            <x-shell.field :label="__('trainee.invitation.password')" name="password" type="password" autocomplete="new-password" required autofocus reveal />
            <x-shell.field :label="__('trainee.invitation.confirmation')" name="password_confirmation" type="password" autocomplete="new-password" required reveal />

            {{-- Says what the button does, so nobody is surprised to land in a course. --}}
            <p class="note">{{ __('trainee.invitation.signed_in') }}</p>

            <div class="card-actions">
                <x-shell.button>{{ __('trainee.invitation.submit') }}</x-shell.button>
            </div>
        </form>
    </div>
@endsection
