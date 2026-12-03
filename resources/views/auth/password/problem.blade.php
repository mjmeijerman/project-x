@extends('layouts.plain')

@section('title', __('admin.reset.title'))

@section('content')
    <h1>{{ __('admin.reset.title') }}</h1>
    <p class="lede">{{ __('admin.reset.problem') }}</p>

    <p><a href="{{ route('password.request.show') }}">{{ __('admin.reset.submit') }}</a></p>
@endsection
