@extends('layouts.learner')

@section('title', __('two_factor.recovery.title'))

@section('content')
    <x-shell.head :title="__('two_factor.recovery.title')" :lede="__('two_factor.recovery.lede')" />

    @if ($errors->any())
        <x-shell.alert tone="error">{{ $errors->first() }}</x-shell.alert>
    @endif

    <div class="card">
        <form method="POST" action="{{ route('two_factor.recovery.verify') }}">
            @csrf

            <x-shell.field
                :label="__('two_factor.recovery.code')"
                name="code"
                type="text"
                autocomplete="one-time-code"
                required
                autofocus
                :help="__('two_factor.recovery.code_help')"
            />

            <div class="card-actions">
                <x-shell.button>{{ __('two_factor.recovery.submit') }}</x-shell.button>
            </div>
        </form>
    </div>

    <p class="note"><a href="{{ route('two_factor.show') }}">{{ __('two_factor.recovery.back') }}</a></p>
@endsection
