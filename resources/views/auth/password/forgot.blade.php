@extends('layouts.plain')

@section('title', __('admin.reset.title'))

@section('content')
    <h1>{{ __('admin.reset.title') }}</h1>
    <p class="lede">{{ __('admin.reset.explain') }}</p>

    <form method="POST" action="{{ route('password.request.send') }}" class="stack">
        @csrf
        <x-shell.field :label="__('admin.reset.email')" name="email" type="email" autocomplete="username" required autofocus />
        <x-shell.button type="submit">{{ __('admin.reset.submit') }}</x-shell.button>
    </form>

    <p class="note"><a href="{{ route('login') }}">{{ __('trainee.login.title') }}</a></p>
@endsection
