@extends('layouts.learner')

@section('title', __('two_factor.manage.title'))

@section('content')
    <x-shell.head :title="__('two_factor.manage.title')" :lede="__('two_factor.manage.lede')" />

    @if ($errors->any())
        <x-shell.alert tone="error">{{ $errors->first() }}</x-shell.alert>
    @endif

    <div class="card">
        <form method="POST" action="{{ route('two_factor.manage.verify') }}">
            @csrf

            <x-shell.field
                :label="__('two_factor.manage.code')"
                name="code"
                type="text"
                autocomplete="one-time-code"
                required
                autofocus
                :help="__('two_factor.manage.code_help')"
            />

            <div class="card-actions">
                <x-shell.button>{{ __('two_factor.manage.submit') }}</x-shell.button>
            </div>
        </form>
    </div>
@endsection
