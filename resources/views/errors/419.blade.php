@extends('errors.layout')

@section('title', __('Session expired'))
@section('icon_class', 'icon-amber')

@section('icon')
    <svg width="28" height="28" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
    </svg>
@endsection

@section('heading', __('Session expired'))
@section('message', __('This page stayed open for a while. Please reload to continue safely.'))

@section('actions')
    <button type="button" onclick="window.location.reload()" class="btn btn-primary">{{ __('Reload Page') }}</button>
    <a href="{{ url('/') }}" class="btn btn-secondary">{{ __('Go to Home') }}</a>
@endsection
