@extends('errors.layout')

@section('title', __('Please slow down'))
@section('icon_class', 'icon-amber')

@section('icon')
    <svg width="28" height="28" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" d="M13 10V3L4 14h7v7l9-11h-7z" />
    </svg>
@endsection

@section('heading', __('Please slow down'))
@section('message', __('You are performing actions a bit too quickly. Please wait a moment and try again.'))

@section('actions')
    <button type="button" onclick="window.location.reload()" class="btn btn-primary">{{ __('Try Again') }}</button>
    <a href="{{ url('/') }}" class="btn btn-secondary">{{ __('Go to Home') }}</a>
@endsection
