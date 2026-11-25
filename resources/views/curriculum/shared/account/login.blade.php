<x-curriculum.sign-in-frame title="Sign in" description="Use the account the Super Admin created for you.">
    @if (session('curriculum-success'))
        <p class="alert alert-success mt-6" role="status">{{ session('curriculum-success') }}</p>
    @endif
    @if ($errors->any())
        <p class="alert alert-danger mt-6" role="alert">{{ $errors->first() }}</p>
    @endif
    <form
        method="POST"
        action="{{ route('login.store') }}"
        class="mt-6 space-y-4"
    >
        @csrf
        <div>
            <label for="login-email" class="field-label">Email</label>
            <input
                id="login-email"
                name="email"
                type="email"
                class="control"
                value="{{ old('email') }}"
                autocomplete="username"
                required
                autofocus
            />
        </div>
        <div>
            <label for="login-password" class="field-label">Password</label>
            <input
                id="login-password"
                name="password"
                type="password"
                class="control"
                autocomplete="current-password"
                required
            />
        </div>
        <button class="button-primary w-full" type="submit">Sign in</button>
    </form>
    <p class="sign-in-card-foot">Forgot your password? Ask the Super Admin to reset it.</p>
    @if ($showSampleRoles)
        <x-slot:after>
            <p class="sign-in-dev-note">
                Local development only:
                <a class="text-link underline" href="{{ route('curricula.preview') }}">Sign in as a sample role</a>
            </p>
        </x-slot:after>
    @endif
</x-curriculum.sign-in-frame>
