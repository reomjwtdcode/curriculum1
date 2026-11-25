<main class="mx-auto max-w-md px-5 py-12">
    <p class="context-label">CLSU Curriculum Module</p>
    <h1 class="mt-3 text-3xl font-semibold">Sign in</h1>
    @if (session('curriculum-success'))
        <p class="alert alert-success mt-6" role="status">{{ session('curriculum-success') }}</p>
    @endif
    @if ($errors->any())
        <p class="alert alert-danger mt-6" role="alert">{{ $errors->first() }}</p>
    @endif
    <form
        method="POST"
        action="{{ route('login.store') }}"
        class="panel mt-6 space-y-4 p-6"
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
        <button class="button-primary" type="submit">Sign in</button>
    </form>
    <p class="mt-6 text-sm text-muted">Forgot your password? Ask the Super Admin to reset it.</p>
    @if ($showSampleRoles)
        <p class="mt-4 text-sm text-muted">
            Local development only:
            <a class="text-cobra-green underline" href="{{ route('curricula.preview') }}">Sign in as a sample role</a>
        </p>
    @endif
</main>
