<?php

use Illuminate\Auth\Events\Lockout;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Validate;
use Livewire\Volt\Component;

new #[Layout('components.layouts.auth')] class extends Component {
    #[Validate('required|string')]
    public string $login_field = '';

    #[Validate('required|string')]
    public string $password = '';

    public bool $remember = false;

    /**
     * Handle an incoming authentication request.
     */
    public function login(): void
    {
        $this->validate();

        $this->ensureIsNotRateLimited();

        // Buscar usuario por email o cédula
        $user = \App\Models\User::findByEmailOrCedula($this->login_field);

        if (! $user || ! Auth::attempt(['id' => $user->id, 'password' => $this->password], $this->remember)) {
            RateLimiter::hit($this->throttleKey());

            throw ValidationException::withMessages([
                'login_field' => __('auth.failed'),
            ]);
        }

        // Un integrante dado de baja conserva su cuenta y su historial de
        // pedidos, pero no debe poder seguir comprando.
        if (Auth::user()->isBlockedByInactiveEmployee()) {
            Auth::logout();
            Session::invalidate();
            Session::regenerateToken();

            throw ValidationException::withMessages([
                'login_field' => 'Tu acceso a la tienda fue desactivado porque ya no figuras como integrante activo.',
            ]);
        }

        RateLimiter::clear($this->throttleKey());
        Session::regenerate();

        // Los administradores van al dashboard; los integrantes, a la tienda.
        $user = Auth::user();
        $redirectUrl = route('dashboard');

        if (! $user->hasRole(['Super Admin', 'admin']) && $user->hasRole(['empleado', 'supervisor'])) {
            $redirectUrl = route('public.orders');
        }

        $this->dispatch('redirect-now', $redirectUrl);
    }

    /**
     * Ensure the authentication request is not rate limited.
     */
    protected function ensureIsNotRateLimited(): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey(), 5)) {
            return;
        }

        event(new Lockout(request()));

        $seconds = RateLimiter::availableIn($this->throttleKey());

        throw ValidationException::withMessages([
            'login_field' => trans('auth.throttle', [
                'seconds' => $seconds,
                'minutes' => ceil($seconds / 60),
            ]),
        ]);
    }

    /**
     * Get the authentication rate limiting throttle key for the request.
     */
    protected function throttleKey(): string
    {
        return Str::transliterate(Str::lower($this->login_field).'|'.request()->ip());
    }
}; ?>

<div class="flex flex-col gap-6">
    <x-auth-header :title="__('Log in to your account')" :description="__('Enter your email or cedula and password below to log in')" />

    <!-- Session Status -->
    <x-auth-session-status class="text-center" :status="session('status')" />
    

    <form wire:submit="login" class="flex flex-col gap-6">
        <!-- Email or Cedula -->
        <flux:input
            wire:model="login_field"
            :label="__('Email or Cedula')"
            type="text"
            required
            autofocus
            autocomplete="username"
            placeholder="001-0000000-0"
            inputmode="text"
        />

        <!-- Password -->
        <div class="relative">
            <flux:input
                wire:model="password"
                :label="__('Password')"
                type="password"
                required
                autocomplete="current-password"
                :placeholder="__('Password')"
                viewable
            />

            @if (Route::has('password.request'))
                <flux:link class="absolute end-0 top-0 text-sm" :href="route('password.request')" wire:navigate>
                    {{ __('Forgot your password?') }}
                </flux:link>
            @endif
        </div>

        <!-- Remember Me -->
        <flux:checkbox wire:model="remember" :label="__('Remember me')" />

        <div class="flex items-center justify-end">
            <flux:button variant="primary" type="submit" class="h-11 w-full">{{ __('Log in') }}</flux:button>
        </div>
    </form>

    @if (Route::has('register'))
        <div class="text-center">
            <flux:link :href="route('register')" wire:navigate>
                {{ __('Don\'t have an account?') }}
            </flux:link>
        </div>
    @endif
</div>

<script>
document.addEventListener('livewire:init', () => {
    Livewire.on('redirect-now', (url) => {
        window.location.href = url;
    });
});
</script>
