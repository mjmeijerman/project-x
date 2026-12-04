@extends('layouts.learner')

@section('title', __('two_factor.enrol.codes_title'))

@section('content')
    <x-shell.head :title="__('two_factor.enrol.codes_title')" :lede="__('two_factor.enrol.codes_lede')" />

    <x-shell.alert tone="error">{{ __('two_factor.enrol.codes_warning') }}</x-shell.alert>

    <div class="card">
        <ul class="recovery-codes">
            @foreach ($codes as $code)
                <li><code>{{ $code }}</code></li>
            @endforeach
        </ul>
    </div>

    <form method="POST" action="{{ route('two_factor.finish') }}">
        @csrf
        <div class="card-actions">
            <x-shell.button>{{ __('two_factor.enrol.codes_saved') }}</x-shell.button>
        </div>
    </form>
@endsection
