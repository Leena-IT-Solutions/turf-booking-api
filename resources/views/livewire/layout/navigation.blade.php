<?php

use App\Livewire\Actions\Logout;
use Livewire\Volt\Component;

new class extends Component
{
    /**
     * Log the current user out of the application.
     */
    public function logout(Logout $logout): void
    {
        $logout();

        $this->redirect('/', navigate: true);
    }
}; ?>

@php
    $userNames = explode(' ', auth()->user()->name);
    $userInitials = strtoupper(substr($userNames[0], 0, 1) . (isset($userNames[1]) ? substr($userNames[1], 0, 1) : ''));
    $unreadSupportCount = \App\Models\SupportMessage::where('sender_id', '!=', auth()->id())->where('is_read_by_admin', false)->count();

    $activeClass = 'active-menu-item bg-indigo-50/80 text-indigo-700 font-semibold border-l-4 border-indigo-600 rounded-l-none pl-2 shadow-xs';
    $inactiveClass = 'text-gray-600  hover:bg-gray-50  hover:text-gray-900 ';
    $activeSvgClass = 'text-indigo-600 ';
    $inactiveSvgClass = 'text-gray-500';
@endphp

<div>
    <style>
        .custom-scrollbar::-webkit-scrollbar {
            width: 4px;
        }
        .custom-scrollbar::-webkit-scrollbar-track {
            background: transparent;
        }
        .custom-scrollbar::-webkit-scrollbar-thumb {
            background: rgba(156, 163, 175, 0.25);
            border-radius: 9999px;
        }
        .custom-scrollbar::-webkit-scrollbar-thumb:hover {
            background: rgba(156, 163, 175, 0.45);
        }
    </style>
    <!-- Mobile Header -->
    <header class="lg:hidden fixed top-0 left-0 right-0 z-30 h-16 bg-white border-b border-gray-200 flex items-center justify-between px-4">
        <div class="flex items-center gap-2">
            <button @click="sidebarOpen = true" class="p-2 rounded-lg text-gray-500 hover:bg-gray-100 focus:outline-none">
                <svg class="h-6 w-6" stroke="currentColor" fill="none" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
                </svg>
            </button>
            <span class="font-bold text-lg text-gray-900">TurfBooking</span>
        </div>
        <div class="flex items-center">
            <a href="{{ route('profile') }}" wire:navigate class="h-9 w-9 rounded-xl bg-gradient-to-tr from-indigo-600 to-violet-500 text-white flex items-center justify-center font-bold text-xs shadow-md shadow-indigo-500/20">
                {{ $userInitials }}
            </a>
        </div>
    </header>

    <!-- Desktop Sidebar (always visible on lg screens) -->
    <aside class="fixed inset-y-0 left-0 z-20 hidden w-64 border-r border-gray-200 bg-white lg:flex flex-col justify-between">
        <div class="flex flex-col flex-1 min-h-0">
            <!-- Sidebar Brand Section -->
            <div class="h-16 shrink-0 flex items-center px-6 border-b border-gray-100">
                <a href="{{ route('dashboard') }}" wire:navigate class="flex items-center gap-2">
                    <x-application-logo class="h-8 w-auto fill-current text-indigo-600" />
                    <span class="font-bold text-lg text-gray-900">{{ config('app.name', 'TurfBooking') }}</span>
                </a>
            </div>
            <!-- Navigation Links -->
            <nav class="flex-1 overflow-y-auto custom-scrollbar px-3 py-2.5 space-y-4" x-init="setTimeout(() => { $el.querySelector('.active-menu-item')?.scrollIntoView({ block: 'center', behavior: 'smooth' }) }, 150)">
                <!-- Administrator Section -->
                @if (auth()->user()->hasRole('saas-admin'))
                    <!-- Administrator -->
                    <div class="space-y-1">
                        <div class="px-3 py-1 text-[9px] font-black uppercase text-gray-400 tracking-widest">{{ __('Administrator') }}</div>
                        <a href="{{ route('saas.administrator') }}" wire:navigate class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('saas.administrator') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('saas.administrator') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M5.121 17.804A13.937 13.937 0 0112 16c2.5 0 4.847.655 6.879 1.804M15 10a3 3 0 11-6 0 3 3 0 016 0zm6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                            <span class="ms-3">{{ __('Administrator') }}</span>
                        </a>
                        <a href="{{ route('saas.turfs') }}" wire:navigate class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('saas.turfs') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('saas.turfs') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <rect x="3" y="4" width="18" height="16" rx="2" stroke-width="2" />
                                <line x1="12" y1="4" x2="12" y2="20" stroke-width="1.75" />
                                <circle cx="12" cy="12" r="3" stroke-width="1.75" />
                            </svg>
                            <span class="ms-3">{{ __('Turfs Directory') }}</span>
                        </a>
                        <a href="{{ route('saas.turf-verification') }}" wire:navigate class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('saas.turf-verification') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('saas.turf-verification') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" />
                            </svg>
                            <span class="ms-3">{{ __('Turf Verification') }}</span>
                        </a>
                        <a href="{{ route('saas.whatsapp-onboarding') }}" wire:navigate class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('saas.whatsapp-onboarding') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('saas.whatsapp-onboarding') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z" />
                            </svg>
                            <span class="ms-3">{{ __('WhatsApp Onboarding') }}</span>
                        </a>
                        <a href="{{ route('saas.users') }}" wire:navigate class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('saas.users') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('saas.users') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z" />
                            </svg>
                            <span class="ms-3">{{ __('User Accounts') }}</span>
                        </a>
                    </div>

                    <!-- Business Section -->
                    <div class="space-y-1">
                        <div class="px-3 py-1 text-[9px] font-black uppercase text-gray-400 tracking-widest">{{ __('Business') }}</div>
                        <a href="{{ route('saas.subscriptions') }}" wire:navigate class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('saas.subscriptions') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('saas.subscriptions') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10" />
                            </svg>
                            <span class="ms-3">{{ __('Subscription') }}</span>
                        </a>
                        <a href="{{ route('saas.commissions') }}" wire:navigate class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('saas.commissions') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('saas.commissions') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                            <span class="ms-3">{{ __('Commission') }}</span>
                        </a>
                        <a href="{{ route('saas.payouts') }}" wire:navigate class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('saas.payouts') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('saas.payouts') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z" />
                            </svg>
                            <span class="ms-3">{{ __('Turf Payouts') }}</span>
                        </a>
                        <a href="{{ route('saas.reports') }}" wire:navigate class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('saas.reports') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('saas.reports') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                            </svg>
                            <span class="ms-3">{{ __('Network Reports') }}</span>
                        </a>
                    </div>

                    <!-- Bootstrap Section -->
                    <div class="space-y-1">
                        <div class="px-3 py-1 text-[9px] font-black uppercase text-gray-400 tracking-widest">{{ __('Bootstrap') }}</div>
                        <a href="{{ route('saas.slot-categories') }}" wire:navigate class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('saas.slot-categories') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('saas.slot-categories') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M7 7h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z" />
                            </svg>
                            <span class="ms-3">{{ __('Slot Categories') }}</span>
                        </a>
                        <a href="{{ route('saas.slots') }}" wire:navigate class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('saas.slots') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('saas.slots') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                            <span class="ms-3">{{ __('Slots') }}</span>
                        </a>
                        <a href="{{ route('saas.facilities') }}" wire:navigate class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('saas.facilities') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('saas.facilities') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4" />
                            </svg>
                            <span class="ms-3">{{ __('Facilities') }}</span>
                        </a>
                        <a href="{{ route('saas.equipments') }}" wire:navigate class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('saas.equipments') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('saas.equipments') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4" />
                            </svg>
                            <span class="ms-3">{{ __('Equipments') }}</span>
                        </a>
                        <a href="{{ route('saas.sports') }}" wire:navigate class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('saas.sports') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('saas.sports') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3.055 11H5a2 2 0 012 2v1a2 2 0 002 2 2 2 0 012 2v2.945M8 3.935V5.5A2.5 2.5 0 0010.5 8h.5a2 2 0 012 2 2 2 0 002 2h2a2.5 2.5 0 002.5-2.5V10a2 2 0 012-2h1.064M15 20.488V18a2 2 0 012-2h3.064M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                            <span class="ms-3">{{ __('Sports') }}</span>
                        </a>
                        <a href="{{ route('saas.sliders') }}" wire:navigate class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('saas.sliders') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('saas.sliders') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z" />
                            </svg>
                            <span class="ms-3">{{ __('Slider Manager') }}</span>
                        </a>
                        <a href="{{ route('saas.subscription-packages') }}" wire:navigate class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('saas.subscription-packages') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('saas.subscription-packages') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10" />
                            </svg>
                            <span class="ms-3">{{ __('Subscription Packages') }}</span>
                        </a>
                        <a href="{{ route('saas.payment-gateway-charges') }}" wire:navigate class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('saas.payment-gateway-charges') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('saas.payment-gateway-charges') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z" />
                            </svg>
                            <span class="ms-3">{{ __('Payment Gateway Charges') }}</span>
                        </a>
                    </div>

                    <!-- Settings & Preferences Section -->
                    <div class="space-y-1">
                        <div class="px-3 py-1 text-[9px] font-black uppercase text-gray-400 tracking-widest">{{ __('Settings & Preferences') }}</div>
                        <a href="{{ route('saas.settings.branding') }}" wire:navigate class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('saas.settings.branding', 'saas.settings') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('saas.settings.branding', 'saas.settings') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z" />
                            </svg>
                            <span class="ms-3">{{ __('Branding') }}</span>
                        </a>
                        <a href="{{ route('saas.settings.legal') }}" wire:navigate class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('saas.settings.legal') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('saas.settings.legal') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                            </svg>
                            <span class="ms-3">{{ __('Legal') }}</span>
                        </a>
                        <a href="{{ route('saas.settings.application') }}" wire:navigate class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('saas.settings.application') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('saas.settings.application') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z" />
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                            </svg>
                            <span class="ms-3">{{ __('Application') }}</span>
                        </a>
                        <a href="{{ route('saas.settings.credentials') }}" wire:navigate class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('saas.settings.credentials') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('saas.settings.credentials') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 7a2 2 0 012 2m4 0a6 6 0 01-7.743 5.743L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.586a1 1 0 01.293-.707l5.964-5.964A6 6 0 1121 9z" />
                            </svg>
                            <span class="ms-3">{{ __('Credentials') }}</span>
                        </a>
                        <a href="{{ route('saas.notifications.send') }}" wire:navigate class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('saas.notifications.*') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('saas.notifications.*') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" />
                            </svg>
                            <span class="ms-3">{{ __('Push Notifications') }}</span>
                        </a>
                    </div>

                    <!-- Support Section -->
                    <div class="space-y-1">
                        <div class="px-3 py-1 text-[9px] font-black uppercase text-gray-400 tracking-widest">{{ __('Support') }}</div>
                        <a href="{{ route('saas.contact-messages') }}" wire:navigate class="flex items-center justify-between px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('saas.contact-messages') ? $activeClass : $inactiveClass }}">
                            <div class="flex items-center">
                                <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('saas.contact-messages') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M20 13V6a2 2 0 00-2-2H6a2 2 0 00-2 2v7m16 0a2 2 0 01-2 2H6a2 2 0 01-2-2m16 0V9a2 2 0 00-2-2M4 11v4a2 2 0 002 2h12a2 2 0 002-2v-4M9 21h6" />
                                </svg>
                                <span class="ms-3">{{ __('Contact Messages') }}</span>
                            </div>
                            @php
                                $unreadContactCount = \Schema::hasTable('contact_messages') ? \App\Models\ContactMessage::where('is_read', false)->count() : 0;
                            @endphp
                            @if ($unreadContactCount > 0)
                                <span class="h-5 w-5 bg-emerald-500 text-white rounded-full flex items-center justify-center text-[9px] font-black">
                                    {{ $unreadContactCount }}
                                </span>
                            @endif
                        </a>
                        <a href="{{ route('saas.support') }}" wire:navigate class="flex items-center justify-between px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('saas.support') ? $activeClass : $inactiveClass }}">
                            <div class="flex items-center">
                                <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('saas.support') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z" />
                                </svg>
                                <span class="ms-3">{{ __('Support Chat') }}</span>
                            </div>
                            @if ($unreadSupportCount > 0)
                                <span class="h-5 w-5 bg-emerald-500 text-white rounded-full flex items-center justify-center text-[9px] font-black">
                                    {{ $unreadSupportCount }}
                                </span>
                            @endif
                        </a>
                    </div>
                @elseif (auth()->user()->hasRole('marketing'))
                    <!-- Marketing & Turf Onboarding Section -->
                    <div class="space-y-1">
                        <div class="px-3 py-1 text-[9px] font-black uppercase text-gray-400 tracking-widest">{{ __('Turf Onboarding') }}</div>
                        <a href="{{ route('saas.turfs') }}" wire:navigate class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('saas.turfs') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('saas.turfs') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <rect x="3" y="4" width="18" height="16" rx="2" stroke-width="2" />
                                <line x1="12" y1="4" x2="12" y2="20" stroke-width="1.75" />
                                <circle cx="12" cy="12" r="3" stroke-width="1.75" />
                            </svg>
                            <span class="ms-3">{{ __('Turfs Directory') }}</span>
                        </a>
                        <a href="{{ route('saas.turf-verification') }}" wire:navigate class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('saas.turf-verification') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('saas.turf-verification') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" />
                            </svg>
                            <span class="ms-3">{{ __('Turf Verification') }}</span>
                        </a>
                        <a href="{{ route('saas.whatsapp-onboarding') }}" wire:navigate class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('saas.whatsapp-onboarding') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('saas.whatsapp-onboarding') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z" />
                            </svg>
                            <span class="ms-3">{{ __('WhatsApp Onboarding') }}</span>
                        </a>
                        <a href="{{ route('saas.users') }}" wire:navigate class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('saas.users') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('saas.users') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z" />
                            </svg>
                            <span class="ms-3">{{ __('User Accounts') }}</span>
                        </a>
                    </div>

                    <!-- Master Setup Section -->
                    <div class="space-y-1">
                        <div class="px-3 py-1 text-[9px] font-black uppercase text-gray-400 tracking-widest">{{ __('Master Setup') }}</div>
                        <a href="{{ route('saas.facilities') }}" wire:navigate class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('saas.facilities') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('saas.facilities') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4" />
                            </svg>
                            <span class="ms-3">{{ __('Facilities') }}</span>
                        </a>
                        <a href="{{ route('saas.equipments') }}" wire:navigate class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('saas.equipments') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('saas.equipments') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4" />
                            </svg>
                            <span class="ms-3">{{ __('Equipments') }}</span>
                        </a>
                        <a href="{{ route('saas.sports') }}" wire:navigate class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('saas.sports') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('saas.sports') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3.055 11H5a2 2 0 012 2v1a2 2 0 002 2 2 2 0 012 2v2.945M8 3.935V5.5A2.5 2.5 0 0010.5 8h.5a2 2 0 012 2 2 2 0 002 2h2a2.5 2.5 0 002.5-2.5V10a2 2 0 012-2h1.064M15 20.488V18a2 2 0 012-2h3.064M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                            <span class="ms-3">{{ __('Sports') }}</span>
                        </a>
                    </div>
                @endif

                <!-- Turf Admin Section -->
                @if (auth()->user()->hasRole('turf-admin'))
                    <!-- Business Overview -->
                    <div class="space-y-1">
                        <div class="px-3 py-1 text-[9px] font-black uppercase text-gray-400 tracking-widest">{{ __('Business Overview') }}</div>
                        <a href="{{ route('turf.dashboard') }}" wire:navigate class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('turf.dashboard') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('turf.dashboard') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6" />
                            </svg>
                            <span class="ms-3">{{ __('Turf Dashboard') }}</span>
                        </a>
                        <a href="{{ route('turf.business') }}" wire:navigate class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('turf.business') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('turf.business') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                            <span class="ms-3">{{ __('Business & Earnings') }}</span>
                        </a>
                        <a href="{{ route('turf.banking') }}" wire:navigate class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('turf.banking') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('turf.banking') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M8 14v3m4-3v3m4-3v3M3 21h18M3 10h18M3 7l9-4 9 4M4 10h16v11H4V10z" />
                            </svg>
                            <span class="ms-3">{{ __('Banking') }}</span>
                        </a>
                    </div>


                    <!-- Operations -->
                    <div class="space-y-1">
                        <div class="px-3 py-1 text-[9px] font-black uppercase text-gray-400 tracking-widest">{{ __('Operations') }}</div>
                        <a href="{{ route('turf.client-bookings') }}" wire:navigate class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('turf.client-bookings') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('turf.client-bookings') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z" />
                            </svg>
                            <span class="ms-3">{{ __('Client Bookings') }}</span>
                        </a>
                        <a href="{{ route('turf.bookings') }}" wire:navigate class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('turf.bookings') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('turf.bookings') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                            </svg>
                            <span class="ms-3">{{ __('Bookings') }}</span>
                        </a>
                        <a href="{{ route('turf.cancellations') }}" wire:navigate class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('turf.cancellations') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('turf.cancellations') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636" />
                            </svg>
                            <span class="ms-3">{{ __('Cancellation & Refunds') }}</span>
                        </a>
                        <a href="{{ route('turf.slot-locks') }}" wire:navigate class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('turf.slot-locks') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('turf.slot-locks') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
                            </svg>
                            <span class="ms-3">{{ __('Slot Locks') }}</span>
                        </a>
                        <a href="{{ route('turf.subscription') }}" wire:navigate class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('turf.subscription') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('turf.subscription') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10" />
                            </svg>
                            <span class="ms-3">{{ __('Subscription') }}</span>
                        </a>
                        <a href="{{ route('turf.staff') }}" wire:navigate class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('turf.staff') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('turf.staff') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z" />
                            </svg>
                            <span class="ms-3">{{ __('Admin & Manager') }}</span>
                        </a>
                    </div>

                    <!-- Reports -->
                    <div class="space-y-1">
                        <div class="px-3 py-1 text-[9px] font-black uppercase text-gray-400 tracking-widest">{{ __('Reports') }}</div>
                        <a href="{{ route('turf.reports.overview') }}" wire:navigate class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('turf.reports.overview') || (request()->routeIs('turf.reports') && !request()->routeIs('turf.reports.*')) ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('turf.reports.overview') || (request()->routeIs('turf.reports') && !request()->routeIs('turf.reports.*')) ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z" />
                            </svg>
                            <span class="ms-3">{{ __('Overview') }}</span>
                        </a>
                        <a href="{{ route('turf.reports.bookings') }}" wire:navigate class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('turf.reports.bookings') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('turf.reports.bookings') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                            </svg>
                            <span class="ms-3">{{ __('Bookings Ledger') }}</span>
                        </a>
                        <a href="{{ route('turf.reports.passbook') }}" wire:navigate class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('turf.reports.passbook') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('turf.reports.passbook') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z" />
                            </svg>
                            <span class="ms-3">{{ __('Wallet Passbook') }}</span>
                        </a>
                        <a href="{{ route('turf.reports.historic') }}" wire:navigate class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('turf.reports.historic') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('turf.reports.historic') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M7 12l3-3 3 3 4-4M8 21l4-4 4 4M3 4h18M4 4h16v12a1 1 0 01-1 1H5a1 1 0 01-1-1V4z" />
                            </svg>
                            <span class="ms-3">{{ __('Historic Data') }}</span>
                        </a>
                        <a href="{{ route('turf.reports.turf-earnings') }}" wire:navigate class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('turf.reports.turf-earnings') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('turf.reports.turf-earnings') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                            <span class="ms-3">{{ __('Turf Earnings') }}</span>
                        </a>
                        <a href="{{ route('turf.reports.gst') }}" wire:navigate class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('turf.reports.gst') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('turf.reports.gst') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 14l6-6m-5.5.5h.01m4.99 5h.01M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16l3.5-2 3.5 2 3.5-2 3.5 2z" />
                            </svg>
                            <span class="ms-3">{{ __('GST Output (GSTR-1)') }}</span>
                        </a>
                        <a href="{{ route('turf.reports.cancellations') }}" wire:navigate class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('turf.reports.cancellations') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('turf.reports.cancellations') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M10 14l2-2m0 0l2-2m-2 2l-2-2m2 2l2 2m7-2a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                            <span class="ms-3">{{ __('Cancellations & Refunds') }}</span>
                        </a>
                        <a href="{{ route('turf.reports.commission') }}" wire:navigate class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('turf.reports.commission') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('turf.reports.commission') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 7h6m0 10v-3m-3 3h.01M9 17h.01M9 14h.01M12 14h.01M15 11h.01M12 11h.01M9 11h.01M7 21h10a2 2 0 002-2V5a2 2 0 00-2-2H7a2 2 0 00-2 2v14a2 2 0 002 2z" />
                            </svg>
                            <span class="ms-3">{{ __('Monthly Commission') }}</span>
                        </a>
                        <a href="{{ route('turf.reports.payouts') }}" wire:navigate class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('turf.reports.payouts') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('turf.reports.payouts') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M8 14v3m4-3v3m4-3v3M3 21h18M3 10h18M3 7l9-4 9 4M4 10h16v11H4V10z" />
                            </svg>
                            <span class="ms-3">{{ __('Bank Payout History') }}</span>
                        </a>
                    </div>

                    <!-- Turf Setup -->
                    <div class="space-y-1">
                        <div class="px-3 py-1 text-[9px] font-black uppercase text-gray-400 tracking-widest">{{ __('Turf Setup') }}</div>
                        <a href="{{ route('turf.setup-wizard') }}" wire:navigate class="flex items-center justify-between px-3 py-2 text-sm font-bold rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('turf.setup-wizard') ? $activeClass : 'text-indigo-700 bg-indigo-50/50 hover:bg-indigo-100/70' }}">
                            <div class="flex items-center">
                                <span class="text-base leading-none">✨</span>
                                <span class="ms-3">{{ __('Setup Wizard') }}</span>
                            </div>
                            <span class="px-1.5 py-0.5 rounded-full text-[8px] font-black uppercase tracking-wider bg-indigo-600 text-white">12 Steps</span>
                        </a>
                        <a href="{{ route('turf.qr-code') }}" wire:navigate class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('turf.qr-code') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('turf.qr-code') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v1m6 11h2m-6 0h-2v4m0-11v3m0 0h.01M12 12h4.01M16 20h4M4 12h4m12 0h.01M5 8h2a1 1 0 001-1V5a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1zm12 0h2a1 1 0 001-1V5a1 1 0 00-1-1h-2a1 1 0 00-1 1v2a1 1 0 001 1zM5 20h2a1 1 0 001-1v-2a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1z" />
                            </svg>
                            <span class="ms-3">{{ __('QR Code') }}</span>
                        </a>
                        <a href="{{ route('turf.locations') }}" wire:navigate class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('turf.locations') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('turf.locations') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" />
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" />
                            </svg>
                            <span class="ms-3">{{ __('Locations') }}</span>
                        </a>
                        <a href="{{ route('turf.turfs') }}" wire:navigate class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('turf.turfs') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('turf.turfs') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM14 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zM14 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z" />
                            </svg>
                            <span class="ms-3">{{ __('Turfs') }}</span>
                        </a>
                        <a href="{{ route('turf.photos') }}" wire:navigate class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('turf.photos') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('turf.photos') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z" />
                            </svg>
                            <span class="ms-3">{{ __('Photos') }}</span>
                        </a>
                        <a href="{{ route('turf.facilities') }}" wire:navigate class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('turf.facilities') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('turf.facilities') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4" />
                            </svg>
                            <span class="ms-3">{{ __('Facilities') }}</span>
                        </a>
                        <a href="{{ route('turf.equipments') }}" wire:navigate class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('turf.equipments') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('turf.equipments') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4" />
                            </svg>
                            <span class="ms-3">{{ __('Equipments') }}</span>
                        </a>
                        <a href="{{ route('turf.sports') }}" wire:navigate class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('turf.sports') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('turf.sports') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4M7.835 4.697a3.42 3.42 0 001.946-.806 3.42 3.42 0 014.438 0 3.42 3.42 0 001.946.806 3.42 3.42 0 013.138 3.138 3.42 3.42 0 00.806 1.946 3.42 3.42 0 010 4.438 3.42 3.42 0 00-.806 1.946 3.42 3.42 0 01-3.138 3.138 3.42 3.42 0 00-1.946.806 3.42 3.42 0 01-4.438 0 3.42 3.42 0 00-1.946-.806 3.42 3.42 0 01-3.138-3.138 3.42 3.42 0 00-.806-1.946 3.42 3.42 0 013.138-3.138z" />
                            </svg>
                            <span class="ms-3">{{ __('Sports') }}</span>
                        </a>
                        <a href="{{ route('turf.slots') }}" wire:navigate class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('turf.slots') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('turf.slots') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                            <span class="ms-3">{{ __('Slots') }}</span>
                        </a>
                        <a href="{{ route('turf.pricing') }}" wire:navigate class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('turf.pricing') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('turf.pricing') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                            <span class="ms-3">{{ __('Pricing') }}</span>
                        </a>
                        <a href="{{ route('turf.coupons') }}" wire:navigate class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('turf.coupons') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('turf.coupons') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M7 7h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z" />
                            </svg>
                            <span class="ms-3">{{ __('Coupons') }}</span>
                        </a>
                        <a href="{{ route('turf.taxation') }}" wire:navigate class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('turf.taxation') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('turf.taxation') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 14l6-6m-5.5.5h.01m4.99 5h.01M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16l3.5-2 3.5 2 3.5-2 3.5 2zM10 8.5a.5.5 0 11-1 0 .5.5 0 011 0zm5 5a.5.5 0 11-1 0 .5.5 0 011 0z" />
                            </svg>
                            <span class="ms-3">{{ __('Taxation') }}</span>
                        </a>
                        <a href="{{ route('turf.settings') }}" wire:navigate class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('turf.settings') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('turf.settings') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z" />
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                            </svg>
                            <span class="ms-3">{{ __('Settings') }}</span>
                        </a>
                    </div>
                @endif


                <!-- Customer Section -->
                @if (auth()->check())
                    <div class="space-y-1">
                        <div class="px-3 py-1 text-[9px] font-black uppercase text-gray-400 tracking-widest">{{ __('General') }}</div>
                        <a href="{{ route('dashboard') }}" wire:navigate class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('dashboard') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('dashboard') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6" />
                            </svg>
                            <span class="ms-3">{{ __('Dashboard') }}</span>
                        </a>
                        <a href="{{ route('profile') }}" wire:navigate class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('profile') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('profile') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                            </svg>
                            <span class="ms-3">{{ __('Profile') }}</span>
                        </a>
                        <a href="{{ url('/') }}" target="_blank" class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ $inactiveClass }} group">
                            <svg class="h-5 w-5 text-gray-500 group-hover:text-emerald-600 transition" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M21 12a9 9 0 01-9 9m9-9a9 9 0 00-9-9m9 9H3m9 9a9 9 0 01-9-9m9 9c1.657 0 3-4.03 3-9s-1.343-9-3-9m0 18c-1.657 0-3-4.03-3-9s1.343-9 3-9m-9 9a9 9 0 019-9" />
                            </svg>
                            <span class="ms-3 flex-1">{{ __('Go to Website') }}</span>
                            <svg class="h-3.5 w-3.5 text-gray-400 group-hover:text-emerald-500 transition" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14" />
                            </svg>
                        </a>
                    </div>
                @endif
            </nav>
        </div>

        <!-- Sidebar User Card -->
        <div class="shrink-0 border-t border-gray-100 p-3 bg-gray-50/50">
            <div class="flex items-center justify-between gap-2.5">
                <div class="flex items-center gap-2.5 min-w-0">
                    <div class="h-9 w-9 shrink-0 rounded-xl bg-gradient-to-tr from-indigo-600 to-violet-500 text-white flex items-center justify-center font-bold text-xs shadow-md shadow-indigo-500/20 border border-indigo-200/20">
                        {{ $userInitials }}
                    </div>
                    <div class="min-w-0">
                        <p class="text-xs font-bold text-gray-900 truncate" x-data="{{ json_encode(['name' => auth()->user()->name]) }}" x-text="name" x-on:profile-updated.window="name = $event.detail.name"></p>
                        <p class="text-[10px] text-gray-400 truncate mt-0.5">{{ auth()->user()->email }}</p>
                    </div>
                </div>
                <!-- Sleek Circular Logout Action -->
                <button wire:click="logout" title="{{ __('Log Out') }}" class="h-8 w-8 shrink-0 flex items-center justify-center rounded-lg bg-red-50 text-red-500 hover:bg-red-100 hover:text-red-600 transition cursor-pointer border border-red-100/50">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1" />
                    </svg>
                </button>
            </div>
        </div>
    </aside>

    <!-- Mobile Drawer Backdrop -->
    <div x-show="sidebarOpen" 
         x-transition:enter="transition ease-out duration-300"
         x-transition:enter-start="opacity-0"
         x-transition:enter-end="opacity-100"
         x-transition:leave="transition ease-in duration-200"
         x-transition:leave-start="opacity-100"
         x-transition:leave-end="opacity-0"
         @click="sidebarOpen = false" 
         class="fixed inset-0 z-45 bg-gray-950/40 backdrop-blur-sm lg:hidden"
         style="display: none;"></div>

    <!-- Mobile Drawer Sidebar -->
    <div x-show="sidebarOpen" 
         x-transition:enter="transition ease-out duration-300 transform"
         x-transition:enter-start="-translate-x-full"
         x-transition:enter-end="translate-x-0"
         x-transition:leave="transition ease-in duration-200 transform"
         x-transition:leave-start="translate-x-0"
         x-transition:leave-end="-translate-x-full"
         class="fixed inset-y-0 left-0 z-50 w-64 bg-white border-r border-gray-200 flex flex-col justify-between lg:hidden"
         style="display: none;">
        <div class="flex flex-col flex-1 min-h-0">
            <!-- Sidebar Brand Section -->
            <div class="h-16 shrink-0 flex items-center justify-between px-6 border-b border-gray-100">
                <div class="flex items-center gap-2">
                    <x-application-logo class="h-8 w-auto fill-current text-indigo-600" />
                    <span class="font-bold text-lg text-gray-900">{{ config('app.name', 'TurfBooking') }}</span>
                </div>
                <button @click="sidebarOpen = false" class="p-1 rounded-lg text-gray-500 hover:bg-gray-100 focus:outline-none">
                    <svg class="h-5 w-5" stroke="currentColor" fill="none" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>
            <!-- Navigation Links -->
            <nav class="flex-1 overflow-y-auto custom-scrollbar px-3 py-2.5 space-y-4" x-init="setTimeout(() => { $el.querySelector('.active-menu-item')?.scrollIntoView({ block: 'center', behavior: 'smooth' }) }, 150)">
                <!-- Administrator Section -->
                @if (auth()->user()->hasRole('saas-admin'))
                    <!-- Administrator -->
                    <div class="space-y-1">
                        <div class="px-3 py-1 text-[9px] font-black uppercase text-gray-400 tracking-widest">{{ __('Administrator') }}</div>
                        <a href="{{ route('saas.administrator') }}" wire:navigate @click="sidebarOpen = false" class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('saas.administrator') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('saas.administrator') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M5.121 17.804A13.937 13.937 0 0112 16c2.5 0 4.847.655 6.879 1.804M15 10a3 3 0 11-6 0 3 3 0 016 0zm6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                            <span class="ms-3">{{ __('Administrator') }}</span>
                        </a>
                        <a href="{{ route('saas.turfs') }}" wire:navigate @click="sidebarOpen = false" class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('saas.turfs') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('saas.turfs') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <rect x="3" y="4" width="18" height="16" rx="2" stroke-width="2" />
                                <line x1="12" y1="4" x2="12" y2="20" stroke-width="1.75" />
                                <circle cx="12" cy="12" r="3" stroke-width="1.75" />
                            </svg>
                            <span class="ms-3">{{ __('Turfs Directory') }}</span>
                        </a>
                        <a href="{{ route('saas.turf-verification') }}" wire:navigate @click="sidebarOpen = false" class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('saas.turf-verification') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('saas.turf-verification') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" />
                            </svg>
                            <span class="ms-3">{{ __('Turf Verification') }}</span>
                        </a>
                        <a href="{{ route('saas.whatsapp-onboarding') }}" wire:navigate @click="sidebarOpen = false" class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('saas.whatsapp-onboarding') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('saas.whatsapp-onboarding') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z" />
                            </svg>
                            <span class="ms-3">{{ __('WhatsApp Onboarding') }}</span>
                        </a>
                        <a href="{{ route('saas.users') }}" wire:navigate @click="sidebarOpen = false" class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('saas.users') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('saas.users') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z" />
                            </svg>
                            <span class="ms-3">{{ __('User Accounts') }}</span>
                        </a>
                    </div>

                    <!-- Business Section -->
                    <div class="space-y-1">
                        <div class="px-3 py-1 text-[9px] font-black uppercase text-gray-400 tracking-widest">{{ __('Business') }}</div>
                        <a href="{{ route('saas.subscriptions') }}" wire:navigate @click="sidebarOpen = false" class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('saas.subscriptions') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('saas.subscriptions') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10" />
                            </svg>
                            <span class="ms-3">{{ __('Subscription') }}</span>
                        </a>
                        <a href="{{ route('saas.commissions') }}" wire:navigate @click="sidebarOpen = false" class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('saas.commissions') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('saas.commissions') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                            <span class="ms-3">{{ __('Commission') }}</span>
                        </a>
                        <a href="{{ route('saas.payouts') }}" wire:navigate @click="sidebarOpen = false" class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('saas.payouts') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('saas.payouts') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z" />
                            </svg>
                            <span class="ms-3">{{ __('Turf Payouts') }}</span>
                        </a>
                        <a href="{{ route('saas.reports') }}" wire:navigate @click="sidebarOpen = false" class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('saas.reports') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('saas.reports') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                            </svg>
                            <span class="ms-3">{{ __('Network Reports') }}</span>
                        </a>
                    </div>

                    <!-- Bootstrap Section -->
                    <div class="space-y-1">
                        <div class="px-3 py-1 text-[9px] font-black uppercase text-gray-400 tracking-widest">{{ __('Bootstrap') }}</div>
                        <a href="{{ route('saas.slot-categories') }}" wire:navigate @click="sidebarOpen = false" class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('saas.slot-categories') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('saas.slot-categories') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M7 7h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z" />
                            </svg>
                            <span class="ms-3">{{ __('Slot Categories') }}</span>
                        </a>
                        <a href="{{ route('saas.slots') }}" wire:navigate @click="sidebarOpen = false" class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('saas.slots') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('saas.slots') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                            <span class="ms-3">{{ __('Slots') }}</span>
                        </a>
                        <a href="{{ route('saas.facilities') }}" wire:navigate @click="sidebarOpen = false" class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('saas.facilities') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('saas.facilities') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4" />
                            </svg>
                            <span class="ms-3">{{ __('Facilities') }}</span>
                        </a>
                        <a href="{{ route('saas.equipments') }}" wire:navigate @click="sidebarOpen = false" class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('saas.equipments') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('saas.equipments') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4" />
                            </svg>
                            <span class="ms-3">{{ __('Equipments') }}</span>
                        </a>
                        <a href="{{ route('saas.sports') }}" wire:navigate @click="sidebarOpen = false" class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('saas.sports') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('saas.sports') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3.055 11H5a2 2 0 012 2v1a2 2 0 002 2 2 2 0 012 2v2.945M8 3.935V5.5A2.5 2.5 0 0010.5 8h.5a2 2 0 012 2 2 2 0 002 2h2a2.5 2.5 0 002.5-2.5V10a2 2 0 012-2h1.064M15 20.488V18a2 2 0 012-2h3.064M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                            <span class="ms-3">{{ __('Sports') }}</span>
                        </a>
                        <a href="{{ route('saas.sliders') }}" wire:navigate @click="sidebarOpen = false" class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('saas.sliders') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('saas.sliders') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z" />
                            </svg>
                            <span class="ms-3">{{ __('Slider Manager') }}</span>
                        </a>
                        <a href="{{ route('saas.subscription-packages') }}" wire:navigate @click="sidebarOpen = false" class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('saas.subscription-packages') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('saas.subscription-packages') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10" />
                            </svg>
                            <span class="ms-3">{{ __('Subscription Packages') }}</span>
                        </a>
                        <a href="{{ route('saas.payment-gateway-charges') }}" wire:navigate @click="sidebarOpen = false" class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('saas.payment-gateway-charges') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('saas.payment-gateway-charges') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z" />
                            </svg>
                            <span class="ms-3">{{ __('Payment Gateway Charges') }}</span>
                        </a>
                    </div>

                    <!-- Settings & Preferences Section -->
                    <div class="space-y-1">
                        <div class="px-3 py-1 text-[9px] font-black uppercase text-gray-400 tracking-widest">{{ __('Settings & Preferences') }}</div>
                        <a href="{{ route('saas.settings.branding') }}" wire:navigate @click="sidebarOpen = false" class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('saas.settings.branding', 'saas.settings') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('saas.settings.branding', 'saas.settings') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z" />
                            </svg>
                            <span class="ms-3">{{ __('Branding') }}</span>
                        </a>
                        <a href="{{ route('saas.settings.legal') }}" wire:navigate @click="sidebarOpen = false" class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('saas.settings.legal') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('saas.settings.legal') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                            </svg>
                            <span class="ms-3">{{ __('Legal') }}</span>
                        </a>
                        <a href="{{ route('saas.settings.application') }}" wire:navigate @click="sidebarOpen = false" class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('saas.settings.application') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('saas.settings.application') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z" />
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                            </svg>
                            <span class="ms-3">{{ __('Application') }}</span>
                        </a>
                        <a href="{{ route('saas.settings.credentials') }}" wire:navigate @click="sidebarOpen = false" class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('saas.settings.credentials') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('saas.settings.credentials') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 7a2 2 0 012 2m4 0a6 6 0 01-7.743 5.743L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.586a1 1 0 01.293-.707l5.964-5.964A6 6 0 1121 9z" />
                            </svg>
                            <span class="ms-3">{{ __('Credentials') }}</span>
                        </a>
                        <a href="{{ route('saas.notifications.send') }}" wire:navigate @click="sidebarOpen = false" class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('saas.notifications.*') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('saas.notifications.*') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" />
                            </svg>
                            <span class="ms-3">{{ __('Push Notifications') }}</span>
                        </a>
                    </div>

                    <!-- Support Section -->
                    <div class="space-y-1">
                        <div class="px-3 py-1 text-[9px] font-black uppercase text-gray-400 tracking-widest">{{ __('Support') }}</div>
                        <a href="{{ route('saas.contact-messages') }}" wire:navigate @click="sidebarOpen = false" class="flex items-center justify-between px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('saas.contact-messages') ? $activeClass : $inactiveClass }}">
                            <div class="flex items-center">
                                <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('saas.contact-messages') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M20 13V6a2 2 0 00-2-2H6a2 2 0 00-2 2v7m16 0a2 2 0 01-2 2H6a2 2 0 01-2-2m16 0V9a2 2 0 00-2-2M4 11v4a2 2 0 002 2h12a2 2 0 002-2v-4M9 21h6" />
                                </svg>
                                <span class="ms-3">{{ __('Contact Messages') }}</span>
                            </div>
                            @php
                                $unreadContactCount = \Schema::hasTable('contact_messages') ? \App\Models\ContactMessage::where('is_read', false)->count() : 0;
                            @endphp
                            @if ($unreadContactCount > 0)
                                <span class="h-5 w-5 bg-emerald-500 text-white rounded-full flex items-center justify-center text-[9px] font-black">
                                    {{ $unreadContactCount }}
                                </span>
                            @endif
                        </a>
                        <a href="{{ route('saas.support') }}" wire:navigate @click="sidebarOpen = false" class="flex items-center justify-between px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('saas.support') ? $activeClass : $inactiveClass }}">
                            <div class="flex items-center">
                                <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('saas.support') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z" />
                                </svg>
                                <span class="ms-3">{{ __('Support Chat') }}</span>
                            </div>
                            @if ($unreadSupportCount > 0)
                                <span class="h-5 w-5 bg-emerald-500 text-white rounded-full flex items-center justify-center text-[9px] font-black">
                                    {{ $unreadSupportCount }}
                                </span>
                            @endif
                        </a>
                    </div>
                @elseif (auth()->user()->hasRole('marketing'))
                    <!-- Marketing & Turf Onboarding Section -->
                    <div class="space-y-1">
                        <div class="px-3 py-1 text-[9px] font-black uppercase text-gray-400 tracking-widest">{{ __('Turf Onboarding') }}</div>
                        <a href="{{ route('saas.turfs') }}" wire:navigate @click="sidebarOpen = false" class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('saas.turfs') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('saas.turfs') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <rect x="3" y="4" width="18" height="16" rx="2" stroke-width="2" />
                                <line x1="12" y1="4" x2="12" y2="20" stroke-width="1.75" />
                                <circle cx="12" cy="12" r="3" stroke-width="1.75" />
                            </svg>
                            <span class="ms-3">{{ __('Turfs Directory') }}</span>
                        </a>
                        <a href="{{ route('saas.turf-verification') }}" wire:navigate @click="sidebarOpen = false" class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('saas.turf-verification') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('saas.turf-verification') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" />
                            </svg>
                            <span class="ms-3">{{ __('Turf Verification') }}</span>
                        </a>
                        <a href="{{ route('saas.whatsapp-onboarding') }}" wire:navigate @click="sidebarOpen = false" class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('saas.whatsapp-onboarding') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('saas.whatsapp-onboarding') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z" />
                            </svg>
                            <span class="ms-3">{{ __('WhatsApp Onboarding') }}</span>
                        </a>
                        <a href="{{ route('saas.users') }}" wire:navigate @click="sidebarOpen = false" class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('saas.users') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('saas.users') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z" />
                            </svg>
                            <span class="ms-3">{{ __('User Accounts') }}</span>
                        </a>
                    </div>

                    <!-- Master Setup Section -->
                    <div class="space-y-1">
                        <div class="px-3 py-1 text-[9px] font-black uppercase text-gray-400 tracking-widest">{{ __('Master Setup') }}</div>
                        <a href="{{ route('saas.facilities') }}" wire:navigate @click="sidebarOpen = false" class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('saas.facilities') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('saas.facilities') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4" />
                            </svg>
                            <span class="ms-3">{{ __('Facilities') }}</span>
                        </a>
                        <a href="{{ route('saas.equipments') }}" wire:navigate @click="sidebarOpen = false" class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('saas.equipments') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('saas.equipments') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4" />
                            </svg>
                            <span class="ms-3">{{ __('Equipments') }}</span>
                        </a>
                        <a href="{{ route('saas.sports') }}" wire:navigate @click="sidebarOpen = false" class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('saas.sports') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('saas.sports') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3.055 11H5a2 2 0 012 2v1a2 2 0 002 2 2 2 0 012 2v2.945M8 3.935V5.5A2.5 2.5 0 0010.5 8h.5a2 2 0 012 2 2 2 0 002 2h2a2.5 2.5 0 002.5-2.5V10a2 2 0 012-2h1.064M15 20.488V18a2 2 0 012-2h3.064M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                            <span class="ms-3">{{ __('Sports') }}</span>
                        </a>
                    </div>
                @endif



                <!-- Turf Admin Section -->
                @if (auth()->user()->hasRole('turf-admin'))
                    <!-- Business Overview -->
                    <div class="space-y-1">
                        <div class="px-3 py-1 text-[9px] font-black uppercase text-gray-400 tracking-widest">{{ __('Business Overview') }}</div>
                        <a href="{{ route('turf.dashboard') }}" wire:navigate @click="sidebarOpen = false" class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('turf.dashboard') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('turf.dashboard') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6" />
                            </svg>
                            <span class="ms-3">{{ __('Turf Dashboard') }}</span>
                        </a>
                        <a href="{{ route('turf.business') }}" wire:navigate @click="sidebarOpen = false" class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('turf.business') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('turf.business') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                            <span class="ms-3">{{ __('Business & Earnings') }}</span>
                        </a>
                        <a href="{{ route('turf.banking') }}" wire:navigate @click="sidebarOpen = false" class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('turf.banking') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('turf.banking') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M8 14v3m4-3v3m4-3v3M3 21h18M3 10h18M3 7l9-4 9 4M4 10h16v11H4V10z" />
                            </svg>
                            <span class="ms-3">{{ __('Banking') }}</span>
                        </a>
                    </div>


                    <!-- Operations -->
                    <div class="space-y-1">
                        <div class="px-3 py-1 text-[9px] font-black uppercase text-gray-400 tracking-widest">{{ __('Operations') }}</div>
                        <a href="{{ route('turf.client-bookings') }}" wire:navigate @click="sidebarOpen = false" class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('turf.client-bookings') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('turf.client-bookings') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z" />
                            </svg>
                            <span class="ms-3">{{ __('Client Bookings') }}</span>
                        </a>
                        <a href="{{ route('turf.bookings') }}" wire:navigate @click="sidebarOpen = false" class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('turf.bookings') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('turf.bookings') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                            </svg>
                            <span class="ms-3">{{ __('Bookings') }}</span>
                        </a>
                        <a href="{{ route('turf.cancellations') }}" wire:navigate @click="sidebarOpen = false" class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('turf.cancellations') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('turf.cancellations') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636" />
                            </svg>
                            <span class="ms-3">{{ __('Cancellation & Refunds') }}</span>
                        </a>
                        <a href="{{ route('turf.slot-locks') }}" wire:navigate @click="sidebarOpen = false" class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('turf.slot-locks') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('turf.slot-locks') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
                            </svg>
                            <span class="ms-3">{{ __('Slot Locks') }}</span>
                        </a>
                        <a href="{{ route('turf.subscription') }}" wire:navigate @click="sidebarOpen = false" class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('turf.subscription') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('turf.subscription') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10" />
                            </svg>
                            <span class="ms-3">{{ __('Subscription') }}</span>
                        </a>
                        <a href="{{ route('turf.staff') }}" wire:navigate @click="sidebarOpen = false" class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('turf.staff') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('turf.staff') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z" />
                            </svg>
                            <span class="ms-3">{{ __('Admin & Manager') }}</span>
                        </a>
                    </div>

                    <!-- Reports -->
                    <div class="space-y-1">
                        <div class="px-3 py-1 text-[9px] font-black uppercase text-gray-400 tracking-widest">{{ __('Reports') }}</div>
                        <a href="{{ route('turf.reports.overview') }}" wire:navigate @click="sidebarOpen = false" class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('turf.reports.overview') || (request()->routeIs('turf.reports') && !request()->routeIs('turf.reports.*')) ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('turf.reports.overview') || (request()->routeIs('turf.reports') && !request()->routeIs('turf.reports.*')) ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z" />
                            </svg>
                            <span class="ms-3">{{ __('Overview') }}</span>
                        </a>
                        <a href="{{ route('turf.reports.bookings') }}" wire:navigate @click="sidebarOpen = false" class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('turf.reports.bookings') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('turf.reports.bookings') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                            </svg>
                            <span class="ms-3">{{ __('Bookings Ledger') }}</span>
                        </a>
                        <a href="{{ route('turf.reports.passbook') }}" wire:navigate @click="sidebarOpen = false" class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('turf.reports.passbook') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('turf.reports.passbook') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z" />
                            </svg>
                            <span class="ms-3">{{ __('Wallet Passbook') }}</span>
                        </a>
                        <a href="{{ route('turf.reports.historic') }}" wire:navigate @click="sidebarOpen = false" class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('turf.reports.historic') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('turf.reports.historic') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M7 12l3-3 3 3 4-4M8 21l4-4 4 4M3 4h18M4 4h16v12a1 1 0 01-1 1H5a1 1 0 01-1-1V4z" />
                            </svg>
                            <span class="ms-3">{{ __('Historic Data') }}</span>
                        </a>
                        <a href="{{ route('turf.reports.turf-earnings') }}" wire:navigate @click="sidebarOpen = false" class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('turf.reports.turf-earnings') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('turf.reports.turf-earnings') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                            <span class="ms-3">{{ __('Turf Earnings') }}</span>
                        </a>
                        <a href="{{ route('turf.reports.gst') }}" wire:navigate @click="sidebarOpen = false" class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('turf.reports.gst') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('turf.reports.gst') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 14l6-6m-5.5.5h.01m4.99 5h.01M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16l3.5-2 3.5 2 3.5-2 3.5 2z" />
                            </svg>
                            <span class="ms-3">{{ __('GST Output (GSTR-1)') }}</span>
                        </a>
                        <a href="{{ route('turf.reports.cancellations') }}" wire:navigate @click="sidebarOpen = false" class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('turf.reports.cancellations') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('turf.reports.cancellations') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M10 14l2-2m0 0l2-2m-2 2l-2-2m2 2l2 2m7-2a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                            <span class="ms-3">{{ __('Cancellations & Refunds') }}</span>
                        </a>
                        <a href="{{ route('turf.reports.commission') }}" wire:navigate @click="sidebarOpen = false" class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('turf.reports.commission') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('turf.reports.commission') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 7h6m0 10v-3m-3 3h.01M9 17h.01M9 14h.01M12 14h.01M15 11h.01M12 11h.01M9 11h.01M7 21h10a2 2 0 002-2V5a2 2 0 00-2-2H7a2 2 0 00-2 2v14a2 2 0 002 2z" />
                            </svg>
                            <span class="ms-3">{{ __('Monthly Commission') }}</span>
                        </a>
                        <a href="{{ route('turf.reports.payouts') }}" wire:navigate @click="sidebarOpen = false" class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('turf.reports.payouts') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('turf.reports.payouts') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M8 14v3m4-3v3m4-3v3M3 21h18M3 10h18M3 7l9-4 9 4M4 10h16v11H4V10z" />
                            </svg>
                            <span class="ms-3">{{ __('Bank Payout History') }}</span>
                        </a>
                    </div>

                    <!-- Turf Setup -->
                    <div class="space-y-1">
                        <div class="px-3 py-1 text-[9px] font-black uppercase text-gray-400 tracking-widest">{{ __('Turf Setup') }}</div>
                        <a href="{{ route('turf.setup-wizard') }}" wire:navigate @click="sidebarOpen = false" class="flex items-center justify-between px-3 py-2 text-sm font-bold rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('turf.setup-wizard') ? $activeClass : 'text-indigo-700 bg-indigo-50/50 hover:bg-indigo-100/70' }}">
                            <div class="flex items-center">
                                <span class="text-base leading-none">✨</span>
                                <span class="ms-3">{{ __('Setup Wizard') }}</span>
                            </div>
                            <span class="px-1.5 py-0.5 rounded-full text-[8px] font-black uppercase tracking-wider bg-indigo-600 text-white">12 Steps</span>
                        </a>
                        <a href="{{ route('turf.qr-code') }}" wire:navigate @click="sidebarOpen = false" class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('turf.qr-code') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('turf.qr-code') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v1m6 11h2m-6 0h-2v4m0-11v3m0 0h.01M12 12h4.01M16 20h4M4 12h4m12 0h.01M5 8h2a1 1 0 001-1V5a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1zm12 0h2a1 1 0 001-1V5a1 1 0 00-1-1h-2a1 1 0 00-1 1v2a1 1 0 001 1zM5 20h2a1 1 0 001-1v-2a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1z" />
                            </svg>
                            <span class="ms-3">{{ __('QR Code') }}</span>
                        </a>
                        <a href="{{ route('turf.locations') }}" wire:navigate @click="sidebarOpen = false" class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('turf.locations') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('turf.locations') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" />
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" />
                            </svg>
                            <span class="ms-3">{{ __('Locations') }}</span>
                        </a>
                        <a href="{{ route('turf.turfs') }}" wire:navigate @click="sidebarOpen = false" class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('turf.turfs') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('turf.turfs') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM14 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zM14 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z" />
                            </svg>
                            <span class="ms-3">{{ __('Turfs') }}</span>
                        </a>
                        <a href="{{ route('turf.photos') }}" wire:navigate @click="sidebarOpen = false" class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('turf.photos') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('turf.photos') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z" />
                            </svg>
                            <span class="ms-3">{{ __('Photos') }}</span>
                        </a>
                        <a href="{{ route('turf.facilities') }}" wire:navigate @click="sidebarOpen = false" class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('turf.facilities') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('turf.facilities') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4" />
                            </svg>
                            <span class="ms-3">{{ __('Facilities') }}</span>
                        </a>
                        <a href="{{ route('turf.equipments') }}" wire:navigate @click="sidebarOpen = false" class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('turf.equipments') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('turf.equipments') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4" />
                            </svg>
                            <span class="ms-3">{{ __('Equipments') }}</span>
                        </a>
                        <a href="{{ route('turf.sports') }}" wire:navigate @click="sidebarOpen = false" class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('turf.sports') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('turf.sports') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4M7.835 4.697a3.42 3.42 0 001.946-.806 3.42 3.42 0 014.438 0 3.42 3.42 0 001.946.806 3.42 3.42 0 013.138 3.138 3.42 3.42 0 00.806 1.946 3.42 3.42 0 010 4.438 3.42 3.42 0 00-.806 1.946 3.42 3.42 0 01-3.138 3.138 3.42 3.42 0 00-1.946.806 3.42 3.42 0 01-4.438 0 3.42 3.42 0 00-1.946-.806 3.42 3.42 0 01-3.138-3.138 3.42 3.42 0 00-.806-1.946 3.42 3.42 0 013.138-3.138z" />
                            </svg>
                            <span class="ms-3">{{ __('Sports') }}</span>
                        </a>
                        <a href="{{ route('turf.slots') }}" wire:navigate @click="sidebarOpen = false" class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('turf.slots') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('turf.slots') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                            <span class="ms-3">{{ __('Slots') }}</span>
                        </a>
                        <a href="{{ route('turf.pricing') }}" wire:navigate @click="sidebarOpen = false" class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('turf.pricing') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('turf.pricing') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                            <span class="ms-3">{{ __('Pricing') }}</span>
                        </a>
                        <a href="{{ route('turf.coupons') }}" wire:navigate @click="sidebarOpen = false" class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('turf.coupons') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('turf.coupons') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M7 7h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z" />
                            </svg>
                            <span class="ms-3">{{ __('Coupons') }}</span>
                        </a>
                        <a href="{{ route('turf.taxation') }}" wire:navigate @click="sidebarOpen = false" class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('turf.taxation') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('turf.taxation') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 14l6-6m-5.5.5h.01m4.99 5h.01M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16l3.5-2 3.5 2 3.5-2 3.5 2zM10 8.5a.5.5 0 11-1 0 .5.5 0 011 0zm5 5a.5.5 0 11-1 0 .5.5 0 011 0z" />
                            </svg>
                            <span class="ms-3">{{ __('Taxation') }}</span>
                        </a>
                        <a href="{{ route('turf.settings') }}" wire:navigate @click="sidebarOpen = false" class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('turf.settings') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('turf.settings') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z" />
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                            </svg>
                            <span class="ms-3">{{ __('Settings') }}</span>
                        </a>
                    </div>
                @endif



                <!-- Customer Section -->
                @if (auth()->check())
                    <div class="space-y-1">
                        <div class="px-3 py-1 text-[9px] font-black uppercase text-gray-400 tracking-widest">{{ __('General') }}</div>
                        <a href="{{ route('dashboard') }}" wire:navigate @click="sidebarOpen = false" class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('dashboard') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('dashboard') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6" />
                            </svg>
                            <span class="ms-3">{{ __('Dashboard') }}</span>
                        </a>
                        <a href="{{ route('profile') }}" wire:navigate @click="sidebarOpen = false" class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ request()->routeIs('profile') ? $activeClass : $inactiveClass }}">
                            <svg class="h-5 w-5 text-gray-500 {{ request()->routeIs('profile') ? $activeSvgClass : '' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                            </svg>
                            <span class="ms-3">{{ __('Profile') }}</span>
                        </a>
                        <a href="{{ url('/') }}" target="_blank" @click="sidebarOpen = false" class="flex items-center px-3 py-2 text-sm font-medium rounded-lg transition duration-150 ease-in-out {{ $inactiveClass }} group">
                            <svg class="h-5 w-5 text-gray-500 group-hover:text-emerald-600 transition" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M21 12a9 9 0 01-9 9m9-9a9 9 0 00-9-9m9 9H3m9 9a9 9 0 01-9-9m9 9c1.657 0 3-4.03 3-9s-1.343-9-3-9m0 18c-1.657 0-3-4.03-3-9s1.343-9 3-9m-9 9a9 9 0 019-9" />
                            </svg>
                            <span class="ms-3 flex-1">{{ __('Go to Website') }}</span>
                            <svg class="h-3.5 w-3.5 text-gray-400 group-hover:text-emerald-500 transition" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14" />
                            </svg>
                        </a>
                    </div>
                @endif
            </nav>
        </div>

        <!-- Sidebar User Card -->
        <div class="shrink-0 border-t border-gray-100 p-3 bg-gray-50/50">
            <div class="flex items-center justify-between gap-2.5">
                <div class="flex items-center gap-2.5 min-w-0">
                    <div class="h-9 w-9 shrink-0 rounded-xl bg-gradient-to-tr from-indigo-600 to-violet-500 text-white flex items-center justify-center font-bold text-xs shadow-md shadow-indigo-500/20 border border-indigo-200/20">
                        {{ $userInitials }}
                    </div>
                    <div class="min-w-0">
                        <p class="text-xs font-bold text-gray-900 truncate" x-data="{{ json_encode(['name' => auth()->user()->name]) }}" x-text="name" x-on:profile-updated.window="name = $event.detail.name"></p>
                        <p class="text-[10px] text-gray-400 truncate mt-0.5">{{ auth()->user()->email }}</p>
                    </div>
                </div>
                <!-- Sleek Circular Logout Action -->
                <button wire:click="logout" title="{{ __('Log Out') }}" class="h-8 w-8 shrink-0 flex items-center justify-center rounded-lg bg-red-50 text-red-500 hover:bg-red-100 hover:text-red-600 transition cursor-pointer border border-red-100/50">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1" />
                    </svg>
                </button>
            </div>
        </div>
    </div>
</div>
