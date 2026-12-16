<x-guest-layout>
    <main class="login-page">
        <div class="login-content">
            <header class="text-center">
                <x-authentication-card-logo />
            </header>

            <section class="login-panel" aria-labelledby="login-title">
                <h1 id="login-title">Welcome back</h1>
                <p>Sign in to manage your inventory.</p>

                <x-validation-errors role="alert" class="mt-5" />
                @session('status')
                    <p role="status" class="mt-5 text-green-800">{{ $value }}</p>
                @endsession

                <form method="POST" action="{{ route('login') }}">
                    @csrf
                    <label for="email">Email address</label>
                    <div class="login-field">
                        <svg aria-hidden="true" viewBox="0 0 24 24">
                            <rect x="3" y="5" width="18" height="14" rx="3"/>
                            <path d="m4 7 8 6 8-6"/>
                        </svg>
                        <input id="email" name="email" type="email" autocomplete="username"
                            required value="{{ old('email') }}" placeholder="you@example.com">
                    </div>

                    <label for="password">Password</label>
                    <div class="login-field" x-data="{ visible: false }">
                        <svg aria-hidden="true" viewBox="0 0 24 24">
                            <rect x="4" y="10" width="16" height="11" rx="3"/>
                            <path d="M8 10V7a4 4 0 0 1 8 0v3m-4 5v2"/>
                        </svg>
                        <input id="password" name="password" type="password" x-bind:type="visible ? 'text' : 'password'"
                            autocomplete="current-password" required placeholder="Enter your password">
                        <button type="button" x-cloak x-on:click="visible = !visible"
                            x-bind:aria-label="visible ? 'Hide password' : 'Show password'">
                            <svg aria-hidden="true" viewBox="0 0 24 24">
                                <path d="M2 12Q12-4 22 12Q12 28 2 12Z"/>
                                <circle cx="12" cy="12" r="3"/>
                                <path x-show="visible" d="M3 3l18 18"/>
                            </svg>
                        </button>
                    </div>

                    <div class="login-options">
                        <label for="remember_me">
                            <input id="remember_me" name="remember" type="checkbox" @checked(old('remember'))>
                            Remember me
                        </label>
                        @if (Route::has('password.request'))
                            <a href="{{ route('password.request') }}">Forgot password?</a>
                        @endif
                    </div>

                    <button type="submit" class="login-submit">
                        Sign in
                        <svg aria-hidden="true" viewBox="0 0 24 24">
                            <path d="M4 12h16m-7-7 7 7-7 7"/>
                        </svg>
                    </button>
                </form>
            </section>

            <footer>&copy; {{ date('Y') }} {{ config('app.name') }}</footer>
        </div>
    </main>

    <style>
        .login-page {
            display: flex;
            min-height: 100vh;
            min-height: 100svh;
            padding: 2rem 1rem;
            background: url("{{ asset('sprocket.svg') }}") left -21vw top -16vw / 53vw auto no-repeat,
                        url("{{ asset('sprocket.svg') }}") right -22vw bottom -19vw / 58vw auto no-repeat,
                        #f3f6fb;
            color: #11203b;
            font-family: Figtree, "Segoe UI", sans-serif;
        }
        .login-content { width: min(100%, 28rem); margin: auto; min-width: 0; }
        .login-panel {
            margin: 1.75rem 0 1.25rem;
            padding: clamp(1.25rem, 5vw, 2.5rem);
            background: white;
            border: 1px solid #dfe6f0;
            border-radius: 1.25rem;
            box-shadow: 0 16px 48px -20px #193a7030, 0 2px 5px #193a7006;
        }
        .login-panel h1 { font-size: 2rem; line-height: 1.2; font-weight: 600; letter-spacing: -.04em; }
        .login-panel h1 + p { margin-top: .4rem; color: #57657c; }
        .login-panel form { margin-top: 1.75rem; font-size: .9rem; font-weight: 600; }
        .login-field { position: relative; margin-top: .45rem; color: #64748b; }
        .login-field + label { display: block; margin-top: 1.25rem; }
        .login-panel svg { width: 20px; height: 20px; fill: none; stroke: currentColor; stroke-width: 1.7; stroke-linecap: round; stroke-linejoin: round; }
        .login-field > svg { position: absolute; top: calc(50% - 10px); left: 14px; pointer-events: none; }
        .login-field input {
            width: 100%;
            padding: .8rem 12px .8rem 44px;
            border: 1px solid #bdc9da;
            border-radius: 10px;
            color: #11203b;
            font-size: 1rem;
            font-weight: 400;
        }
        .login-field input::placeholder { color: #707d91; }
        .login-field #password { padding-right: 48px; }
        .login-field input:focus { outline: none; border-color: #174ad6; box-shadow: 0 0 0 3px #174ad620; }
        .login-field button { position: absolute; right: 2px; top: 0; height: 100%; width: 46px; display: grid; place-items: center; }
        .login-field [x-cloak] { display: none; }
        .login-options { display: flex; flex-wrap: wrap; justify-content: space-between; column-gap: .5rem; margin: .5rem 0 1rem; }
        .login-options > * { display: flex; align-items: center; min-height: 44px; cursor: pointer; }
        .login-options label { gap: .5rem; font-weight: 500; }
        .login-options input { width: 18px; height: 18px; border-radius: 4px; color: #174ad6; }
        .login-options a, .login-field button:hover { color: #174ad6; }
        .login-options a:hover { text-decoration: underline; }
        .login-submit {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: .75rem;
            width: 100%;
            min-height: 52px;
            color: white;
            background: #174ad6;
            border-radius: 10px;
            font-size: 1rem;
        }
        .login-submit:hover { background: #123bb0; }
        .login-page .login-submit:focus-visible { outline: 3px solid #11203b; outline-offset: 3px; }
        .login-page footer { text-align: center; font-size: .825rem; color: #57657c; }
        @media (max-width: 480px), (max-height: 650px) {
            .login-page { padding: 1.25rem .75rem; }
            .login-panel { margin: 1rem 0; padding: 1.25rem; }
            .login-options { font-size: .85rem; }
        }
    </style>
</x-guest-layout>
