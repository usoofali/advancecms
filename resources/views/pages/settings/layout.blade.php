@props(['heading' => '', 'subheading' => '', 'wide' => false])

<div class="flex items-start max-md:flex-col">
    <div class="me-10 w-full pb-4 md:w-[220px]">
        <flux:navlist aria-label="{{ __('Settings') }}">
            <flux:navlist.item :href="route('profile.edit')" wire:navigate>{{ __('Profile') }}</flux:navlist.item>
            <flux:navlist.item :href="route('user-password.edit')" wire:navigate>{{ __('Password') }}
            </flux:navlist.item>
            @if (Laravel\Fortify\Features::canManageTwoFactorAuthentication())
                <flux:navlist.item :href="route('two-factor.show')" wire:navigate>{{ __('Two-factor auth') }}
                </flux:navlist.item>
            @endif
            <flux:navlist.item :href="route('appearance.edit')" wire:navigate>{{ __('Appearance') }}</flux:navlist.item>
            @can('system.manage')
                <flux:navlist.item :href="route('settings.system')" wire:navigate icon="cpu-chip">{{ __('System') }}
                </flux:navlist.item>
            @endcan
            @can('roles.view')
                <flux:navlist.item :href="route('settings.roles')" wire:navigate icon="shield-check">
                    {{ __('Roles & Permissions') }}</flux:navlist.item>
            @endcan
            @can('system.manage')
                <flux:navlist.item :href="route('settings.website')" wire:navigate icon="globe-alt">
                    {{ __('Website Settings') }}</flux:navlist.item>
                <flux:navlist.item :href="route('settings.mail-queue')" wire:navigate icon="envelope">
                    {{ __('Email Queue') }}</flux:navlist.item>
            @endcan
        </flux:navlist>
    </div>

    <flux:separator class="md:hidden" />

    <div class="flex-1 self-stretch max-md:pt-6">
        <flux:heading>{{ $heading ?? '' }}</flux:heading>
        <flux:subheading>{{ $subheading ?? '' }}</flux:subheading>

        <div class="mt-5 w-full {{ $wide ? 'max-w-5xl' : 'max-w-lg' }}">
            {{ $slot }}
        </div>
    </div>
</div>