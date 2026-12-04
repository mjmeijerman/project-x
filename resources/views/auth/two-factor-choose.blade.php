@extends('layouts.learner')

@section('title', __('two_factor.enrol.title'))

@section('content')
    <x-shell.head
        :title="__('two_factor.enrol.title')"
        :lede="$switching ? __('two_factor.enrol.lede_switch') : __('two_factor.enrol.lede')"
    />

    @if (session('status'))
        <x-shell.alert>{{ session('status') }}</x-shell.alert>
    @endif

    <div class="card">
        <form method="POST" action="{{ route('two_factor.enrol.app') }}">
            @csrf
            <h2>{{ __('two_factor.enrol.app_title') }}</h2>
            <p class="note">{{ __('two_factor.enrol.app_explain') }}</p>
            <div class="card-actions">
                <x-shell.button>{{ __('two_factor.enrol.app_choose') }}</x-shell.button>
            </div>
        </form>
    </div>

    <div class="card">
        <form method="POST" action="{{ route('two_factor.enrol.email') }}">
            @csrf
            <h2>{{ __('two_factor.enrol.email_title') }}</h2>
            <p class="note">{{ __('two_factor.enrol.email_explain') }}</p>
            <div class="card-actions">
                <x-shell.button variant="secondary">{{ __('two_factor.enrol.email_choose') }}</x-shell.button>
            </div>
        </form>
    </div>
@endsection
