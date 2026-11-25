<x-curriculum.sign-in-frame title="Change password" :description="$mustChange ? 'Choose your own password to continue.' : null">
    @if ($errors->any())
        <p class="alert alert-danger mt-6" role="alert">{{ $errors->first() }}</p>
    @endif
    <form
        method="POST"
        action="{{ route('account.password.update') }}"
        class="panel mt-6 space-y-4 p-6"
    >
        @csrf
        @method ('PUT')
        <div>
            <label for="current-password" class="field-label">{{ $mustChange ? 'Temporary password' : 'Current password' }}</label>
            <input
                id="current-password"
                name="current_password"
                type="password"
                class="control"
                autocomplete="current-password"
                required
                autofocus
            />
        </div>
        <div>
            <label for="new-password" class="field-label">New password</label>
            <input
                id="new-password"
                name="password"
                type="password"
                class="control"
                autocomplete="new-password"
                minlength="8"
                required
            />
            <p class="mt-1 text-xs text-muted">At least 8 characters.</p>
        </div>
        <div>
            <label for="new-password-confirmation" class="field-label">Confirm new password</label>
            <input
                id="new-password-confirmation"
                name="password_confirmation"
                type="password"
                class="control"
                autocomplete="new-password"
                minlength="8"
                required
            />
        </div>
        <button class="button-primary w-full" type="submit">Change password</button>
    </form>
    <div class="mt-5 flex flex-wrap items-center gap-x-6 gap-y-2 text-sm">
        @unless ($mustChange)
            <a class="text-link" href="{{ route('curricula.index') }}">Back to the module</a>
        @endunless
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button class="text-link" type="submit">Sign out</button>
        </form>
    </div>
</x-curriculum.sign-in-frame>
