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
                <span class="auth-kicker">Account recovery</span>
                <h1>Enter the code we emailed you and choose a new password.</h1>
                <p class="auth-lede">
                    The code is six digits and expires fifteen minutes after it was requested.
                    Pick a password you have not used before.
                </p>
            </div>

            <ul class="auth-points">
                <li>Check the inbox of your invited address</li>
                <li>Codes cannot be reused</li>
                <li>Sign in again once the reset succeeds</li>
            </ul>

            <div class="auth-brand-foot">
                <span>Datamatics Eswatini</span>
                <span>Internal use only</span>
            </div>
        </section>

        <section class="auth-form-side">
            <div class="auth-form-inner">
                <div class="auth-form-heading">
                    <span>Password recovery</span>
                    <h2>Set a new password</h2>
                    <p>Use the six-digit code from your email.</p>
                </div>

                <form class="auth-form" method="POST" action="{{ route('password.reset') }}">
                    @csrf
                    <label class="block">
                        <span class="label">Email address</span>
                        <input class="input h-11" type="email" name="email" value="{{ old('email', $email) }}" required autofocus>
                    </label>

                    <label class="block">
                        <span class="label">Reset code</span>
                        <input class="input h-11 tracking-[0.4em]" name="otp" inputmode="numeric" maxlength="6" value="{{ old('otp') }}" placeholder="000000" required>
                    </label>

                    <label class="block">
                        <span class="label">New password</span>
                        <span class="password-input-wrap">
                            <input class="input h-11 pr-12" type="password" name="password" autocomplete="new-password" required data-password-input>
                            <button class="password-toggle" type="button" aria-label="Show password" data-password-toggle>
                                <svg data-eye-open xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2.06 12.35a10.75 10.75 0 0 1 19.88 0 10.75 10.75 0 0 1-19.88 0"></path><circle cx="12" cy="12" r="3"></circle></svg>
                                <svg class="hidden" data-eye-closed xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m2 2 20 20"></path><path d="M10.58 10.58A2 2 0 0 0 12 14a2 2 0 0 0 1.42-.58"></path><path d="M9.88 4.24A10.56 10.56 0 0 1 12 4c5 0 9.27 3.11 11 8a11.66 11.66 0 0 1-2.18 3.32"></path><path d="M6.61 6.61A11.8 11.8 0 0 0 1 12a11.64 11.64 0 0 0 15.39 6.39"></path></svg>
                            </button>
                        </span>
                    </label>

                    <label class="block">
                        <span class="label">Confirm new password</span>
                        <input class="input h-11" type="password" name="password_confirmation" autocomplete="new-password" required>
                    </label>

                    <button class="btn-primary h-11 w-full" type="submit">Reset password</button>

                    @if($errors->any())
                        <p class="auth-error">{{ $errors->first() }}</p>
                    @endif
                </form>

                <div class="auth-form-row mt-6">
                    <a class="auth-link" href="{{ route('password.request') }}">Request a new code</a>
                    <a class="auth-link" href="{{ route('login') }}">Back to sign in</a>
                </div>
            </div>
        </section>
    </div>
@endsection
