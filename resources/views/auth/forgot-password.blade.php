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
                <h1>Forgot your password? We will email you a reset code.</h1>
                <p class="auth-lede">
                    Self-service recovery is for Human Resources and Management. All other staff
                    should contact Human Resources for help with their password.
                </p>
            </div>

            <ul class="auth-points">
                <li>Code is sent only to a registered address</li>
                <li>One code at a time, valid for 10 minutes</li>
                <li>Your password is unchanged until you reset it</li>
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
                    <h2>Request a reset code</h2>
                    <p>Use the address your account was invited with.</p>
                </div>

                <form class="auth-form" method="POST" action="{{ route('password.email') }}">
                    @csrf
                    <label class="block">
                        <span class="label">Email address</span>
                        <input class="input h-11" type="email" name="email" value="{{ old('email') }}" required autofocus>
                    </label>

                    <button class="btn-primary h-11 w-full" type="submit">Send reset code</button>

                    @if($errors->any())
                        <p class="auth-error">{{ $errors->first() }}</p>
                    @endif
                </form>

                <div class="auth-form-row mt-6">
                    <a class="auth-link" href="{{ route('login') }}">Back to sign in</a>
                    <a class="auth-link" href="{{ route('password.reset.form') }}">I have a code</a>
                </div>
            </div>
        </section>
    </div>
@endsection
