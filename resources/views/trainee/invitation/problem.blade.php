@extends('layouts.learner')

@section('title', __('trainee.invitation.problem.title'))

@section('content')
    <x-shell.head :title="__('trainee.invitation.problem.title')" :lede="$message" />

    <div class="card">
        <form method="POST" action="{{ route('trainee.invitation.resend') }}">
            @csrf

            <x-shell.field :label="__('trainee.invitation.email')" name="email" type="email" :value="old('email', $email)" autocomplete="email" required />

            <div class="card-actions">
                <x-shell.button>{{ __('trainee.invitation.resend') }}</x-shell.button>
            </div>
        </form>
    </div>
@endsection
