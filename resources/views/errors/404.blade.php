@extends('errors.layout')

@section('title', __('Content not found'))
@section('icon_class', 'icon-brand')

@section('icon')
    <svg width="28" height="28" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35m1.85-5.15a7 7 0 11-14 0 7 7 0 0114 0z" />
    </svg>
@endsection

@section('heading', __('Content not found'))
@section('message', __('The link may have changed, or this content is no longer available.'))

@section('actions')
    <a href="{{ url('/') }}" class="btn btn-primary">{{ __('Go to Home') }}</a>
    <button type="button" onclick="window.history.back()" class="btn btn-secondary">{{ __('Go Back') }}</button>
@endsection
