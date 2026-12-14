@extends('errors.layout')

@section('title', __('Temporary service interruption'))
@section('icon_class', 'icon-rose')

@section('icon')
    <svg width="28" height="28" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z" />
    </svg>
@endsection

@section('heading', __('Temporary service interruption'))
@section('message', __('Something went wrong on our side. Please try reloading in a few moments.'))

@section('actions')
    <button type="button" onclick="window.location.reload()" class="btn btn-primary">{{ __('Reload Page') }}</button>
    <a href="{{ url('/') }}" class="btn btn-secondary">{{ __('Go to Home') }}</a>
@endsection
