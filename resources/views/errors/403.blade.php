@extends('errors.layout')

@section('title', __('Access restricted'))
@section('icon_class', 'icon-amber')

@section('icon')
    <svg width="28" height="28" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
    </svg>
@endsection

@section('heading', __('Access restricted'))
@section('message', __('This section is only available to authorized members or community administrators.'))

@section('actions')
    <a href="{{ url('/') }}" class="btn btn-primary">{{ __('Go to Home') }}</a>
    <button type="button" onclick="window.history.back()" class="btn btn-secondary">{{ __('Go Back') }}</button>
@endsection
