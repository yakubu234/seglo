@extends('install.layout')

@section('title', __('Software updates'))

@section('content')
    <h2 class="text-lg font-semibold text-slate-800 mb-2">{{ __('Software updates') }}</h2>
    <p class="text-slate-600 mb-4">{{ __('Online updates are disabled for this installation.') }}</p>
    <a href="{{ route('dashboard') }}" class="text-teal-700 hover:underline">{{ __('Back to dashboard') }}</a>
@endsection
