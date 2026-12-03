@extends('layouts.plain')

@section('title', __('admin.set.title'))

@section('content')
    <h1>{{ __('admin.set.title') }}</h1>
    <p class="lede">{{ __('admin.set.explain') }}</p>

    <form method="POST" action="{{ route('admin.invitation.store', ['token' => $token]) }}" class="stack">
        @csrf
        <x-shell.field :label="__('admin.set.password')" name="password" type="password" autocomplete="new-password" required autofocus reveal />
        <x-shell.field :label="__('admin.set.confirmation')" name="password_confirmation" type="password" autocomplete="new-password" required reveal />
        <x-shell.button type="submit">{{ __('admin.set.submit') }}</x-shell.button>
    </form>
@endsection
