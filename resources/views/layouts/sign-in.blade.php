@extends('layout')

@section('body-class', 'editorial auth-page')
@section('editorial-status', '')

@section('content')
    <section class="auth-card" aria-labelledby="auth-title">
        <header class="auth-card-heading">
            <span class="auth-card-icon"><x-icon name="lock" /></span>
            <h1 id="auth-title">@yield('auth-heading')</h1>
            <p>@yield('auth-description')</p>
        </header>
        @if (session('status'))
            <x-account-feedback :message="session('status')" />
        @endif
        @include('admin.errors')
        @yield('auth-form')
        @hasSection('auth-note')
            <div class="auth-card-note">@yield('auth-note')</div>
        @endif
    </section>
@endsection
