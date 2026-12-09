<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-white dark:bg-zinc-800">
        <a href="#konten" class="sr-only focus:not-sr-only focus:fixed focus:start-4 focus:top-4 focus:z-50 focus:rounded-md focus:bg-white focus:px-4 focus:py-2 focus:text-sm focus:font-medium focus:text-accent-content focus:shadow-lg dark:focus:bg-zinc-900">Langsung ke konten</a>
        <flux:sidebar sticky collapsible="mobile" class="border-e border-zinc-200 bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900">
            <flux:sidebar.header>
                <x-app-logo :sidebar="true" href="{{ route('dashboard') }}" wire:navigate />
                <flux:sidebar.collapse class="lg:hidden" />
            </flux:sidebar.header>

            <flux:sidebar.nav>
                <flux:sidebar.group :heading="__('Platform')" class="grid">
                    <flux:sidebar.item icon="home" :href="route('dashboard')" :current="request()->routeIs('dashboard', 'meetings.show', 'meetings.edit', 'meetings.editor')" wire:navigate>
                        {{ __('Dashboard') }}
                    </flux:sidebar.item>
                    {{-- UC-02: menu "Buat Notula Baru" untuk notulis dan administrator. --}}
                    @can('create', \App\Models\Meeting::class)
                        <flux:sidebar.item icon="plus" :href="route('meetings.create')" :current="request()->routeIs('meetings.create')" wire:navigate>
                            {{ __('New minutes') }}
                        </flux:sidebar.item>
                        {{-- Rekam Sekarang: rapat mendadak, data dilengkapi kemudian. POST agar tidak terpicu prefetch. --}}
                        <form method="POST" action="{{ route('meetings.quick') }}">
                            @csrf
                            <flux:sidebar.item icon="microphone" type="submit" class="w-full">Rekam Sekarang</flux:sidebar.item>
                        </form>
                    @endcan
                    @php
                        $belumDibaca = auth()->user()->unreadNotifications()->count();
                    @endphp
                    <flux:sidebar.item icon="bell" :href="route('notifications')" :current="request()->routeIs('notifications')"
                        :badge="$belumDibaca > 0 ? $belumDibaca : null" wire:navigate data-test="menu-pemberitahuan">
                        Pemberitahuan
                    </flux:sidebar.item>
                </flux:sidebar.group>

                {{-- Modul admin milik C (C6), rutenya di routes/admin.php. --}}
                @can('admin')
                    <flux:sidebar.group :heading="__('Administration')" class="grid">
                        <flux:sidebar.item icon="users" :href="route('admin.users.index')" :current="request()->routeIs('admin.users.*')" wire:navigate>
                            {{ __('Users') }}
                        </flux:sidebar.item>
                        <flux:sidebar.item icon="cog-6-tooth" :href="route('admin.settings')" :current="request()->routeIs('admin.settings')" wire:navigate>
                            {{ __('App settings') }}
                        </flux:sidebar.item>
                        <flux:sidebar.item icon="book-open" :href="route('admin.glossary')" :current="request()->routeIs('admin.glossary')" wire:navigate>
                            {{ __('Glossary') }}
                        </flux:sidebar.item>
                        <flux:sidebar.item icon="key" :href="route('admin.api-tokens')" :current="request()->routeIs('admin.api-tokens', 'admin.api-tokens.*')" wire:navigate>
                            Token API
                        </flux:sidebar.item>
                    </flux:sidebar.group>
                @endcan
            </flux:sidebar.nav>

            <flux:spacer />

            <x-desktop-user-menu class="hidden lg:block" :name="auth()->user()->name" />
        </flux:sidebar>

        <!-- Mobile User Menu -->
        <flux:header class="lg:hidden">
            <flux:sidebar.toggle class="lg:hidden" icon="bars-2" inset="left" />

            <flux:spacer />

            <flux:dropdown position="top" align="end">
                <flux:profile
                    :initials="auth()->user()->initials()"
                    icon-trailing="chevron-down"
                />

                <flux:menu>
                    <flux:menu.radio.group>
                        <div class="p-0 text-sm font-normal">
                            <div class="flex items-center gap-2 px-1 py-1.5 text-start text-sm">
                                <flux:avatar
                                    :name="auth()->user()->name"
                                    :initials="auth()->user()->initials()"
                                />

                                <div class="grid flex-1 text-start text-sm leading-tight">
                                    <flux:heading class="truncate">{{ auth()->user()->name }}</flux:heading>
                                    <flux:text class="truncate">{{ auth()->user()->email }}</flux:text>
                                </div>
                            </div>
                        </div>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <flux:menu.radio.group>
                        <flux:menu.item :href="route('profile.edit')" icon="cog" wire:navigate>
                            {{ __('Settings') }}
                        </flux:menu.item>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <form method="POST" action="{{ route('logout') }}" class="w-full">
                        @csrf
                        <flux:menu.item
                            as="button"
                            type="submit"
                            icon="arrow-right-start-on-rectangle"
                            class="w-full cursor-pointer"
                            data-test="logout-button"
                        >
                            {{ __('Log out') }}
                        </flux:menu.item>
                    </form>
                </flux:menu>
            </flux:dropdown>
        </flux:header>

        {{ $slot }}

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        <x-dialog-konfirmasi />

        @fluxScripts
    </body>
</html>
