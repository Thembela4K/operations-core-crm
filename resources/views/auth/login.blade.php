@extends('layouts.auth')

@section('content')
    <div class="auth-shell">
        <section class="auth-brand">
            <div class="auth-brand-top">
                <div class="auth-logo">
                    @if(file_exists(public_path('images/app-logo.png')))
                        <img src="{{ asset('images/app-logo.png') }}" alt="Datamatics Eswatini">
                    @endif
                </div>
                <span class="auth-kicker">Business Operations Portal</span>
                <h1>Everything the business runs on, in one place.</h1>
                <p class="auth-lede">
                    Clients, tenders, requisitions, payroll and projects — tracked, approved and
                    reported from a single workspace.
                </p>
            </div>

            <ul class="auth-points">
                <li>Sales, tenders and project delivery</li>
                <li>Requisitions, expenses and payroll</li>
                <li>IT service desk and company equipment</li>
            </ul>

            <div class="auth-brand-foot">
                <span>Datamatics Eswatini</span>
                <span>Internal use only</span>
            </div>
        </section>

        <section class="auth-form-side">
            <div class="auth-form-inner">
                <div class="auth-form-heading">
                    <span>Secure sign in</span>
                    <h2>Welcome back</h2>
                    <p>Sign in with your staff account to continue.</p>
                </div>

                <form method="POST" action="{{ route('login.store') }}" class="auth-form">
                    @csrf
                    <label class="block">
                        <span class="label">Username or email</span>
                        <input class="input h-11" name="login" value="{{ old('login') }}" autocomplete="username" required autofocus>
                    </label>

                    <label class="block">
                        <span class="label">Password</span>
                        <span class="password-input-wrap">
                            <input class="input h-11 pr-12" type="password" name="password" autocomplete="current-password" required data-password-input>
                            <button class="password-toggle" type="button" aria-label="Show password" data-password-toggle>
                                <svg data-eye-open xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M2.06 12.35a10.75 10.75 0 0 1 19.88 0 10.75 10.75 0 0 1-19.88 0"></path>
                                    <circle cx="12" cy="12" r="3"></circle>
                                </svg>
                                <svg class="hidden" data-eye-closed xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="m2 2 20 20"></path>
                                    <path d="M10.58 10.58A2 2 0 0 0 12 14a2 2 0 0 0 1.42-.58"></path>
                                    <path d="M9.88 4.24A10.56 10.56 0 0 1 12 4c5 0 9.27 3.11 11 8a11.66 11.66 0 0 1-2.18 3.32"></path>
                                    <path d="M6.61 6.61A11.8 11.8 0 0 0 1 12a11.64 11.64 0 0 0 15.39 6.39"></path>
                                </svg>
                            </button>
                        </span>
                    </label>

                    <div class="auth-form-row">
                        <label class="auth-remember">
                            <input type="checkbox" name="remember" value="1">
                            Remember me
                        </label>
                        <a class="auth-link" href="{{ route('password.request') }}">Forgot password?</a>
                    </div>

                    <button class="btn-primary h-11 w-full" type="submit">Sign in</button>

                    @if($errors->any())
                        <p class="auth-error">{{ $errors->first() }}</p>
                    @endif
                </form>

                <p class="auth-foot-note">Access is restricted to authorised staff of Datamatics Eswatini.</p>
            </div>
        </section>
    </div>
@endsection
