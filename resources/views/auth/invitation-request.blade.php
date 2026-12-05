{{--
    How a stranger gets an account.

    The same form as the page an expired link opens - one email field, one button - because
    "send me a new link" is the same request whether the old link died or never arrived. The
    answer is one sentence either way: whether the address is known is not something this
    page tells you.
--}}
@extends('layouts.learner')

@section('title', __('trainee.invitation.request.title'))

@section('content')
    <x-shell.head
        :title="__('trainee.invitation.request.title')"
        :lede="__('trainee.invitation.request.explain')"
    />

    <div class="card">
        <p>{{ __('trainee.invitation.request.lost') }}</p>

        <form method="POST" action="{{ route('trainee.invitation.resend') }}">
            @csrf

            <x-shell.field :label="__('trainee.invitation.email')" name="email" type="email" autocomplete="email" required />

            <div class="card-actions">
                <x-shell.button>{{ __('trainee.invitation.resend') }}</x-shell.button>
            </div>
        </form>
    </div>

    <p class="note">
        <a href="{{ route('home') }}">{{ __('catalog.landing.page_back') }}</a>
    </p>
@endsection
