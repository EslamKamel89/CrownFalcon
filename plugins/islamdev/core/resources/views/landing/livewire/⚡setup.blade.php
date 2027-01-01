<?php

use Livewire\Component;

new class extends Component {};
?>

<div x-data="{
    apps: ['Sales', 'Inventory', 'Invoices'],
    plan: 'Business',
    price: 29,
    company: 'Northwind Studio',
    owner: 'Maya Chen',
    ready: false,
    get selected() {
        return this.apps.includes('Blogs') && !this.apps.includes('Website')
            ? [...this.apps, 'Website']
            : this.apps;
    },
    toggleApp(name) {
        this.ready = false;
        this.apps = this.apps.includes(name)
            ? this.apps.filter(app => app !== name)
            : [...this.apps, name];
    },
    get address() {
        const slug = this.company.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '');
        return (slug || 'workspace') + '.example.com';
    }
}">
    <x-core::landing.components.apps />

    <section id="pricing" class="border-y border-zinc-200 bg-zinc-50">
        <div class="mx-auto max-w-7xl px-6 py-16 lg:px-12">
            <p class="text-xs font-semibold tracking-[0.15em] text-accent-content uppercase">Launch pricing</p>
            <h2 class="mt-4 text-4xl font-semibold tracking-tight sm:text-5xl">Three months free on every plan.</h2>
            <flux:text size="lg" class="mt-4">Monthly prices in USD per company. No credit card or self-service setup fee.</flux:text>

            <div class="mt-9 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ([
                    ['Starter', 15, '2 users', '1 branch', '2 GB', 'Basic accounting'],
                    ['Business', 29, '5 users', '2 branches', '5 GB', 'CRM and multiple warehouses'],
                    ['Professional', 49, '15 users', '5 branches', '15 GB', 'HR, projects and manufacturing'],
                    ['Enterprise', 99, '30 users', '10 branches', '30 GB', 'Priority support'],
                ] as [$name, $monthly, $users, $branches, $storage, $highlight])
                    <article class="flex flex-col rounded-2xl border border-zinc-200 bg-white p-5 shadow-sm"
                             x-bind:class="plan === '{{ $name }}' && 'ring-2 ring-accent'">
                        <div class="flex items-center justify-between">
                            <h3 class="text-lg font-semibold">{{ $name }}</h3>
                            <span x-show="plan === '{{ $name }}'" class="text-accent-content" aria-label="Selected">
                                <flux:icon.check-circle variant="solid" />
                            </span>
                        </div>
                        <p class="my-5"><span class="text-4xl font-semibold tracking-tight">&#36;{{ $monthly }}</span> / month</p>
                        <ul class="mb-7 grid gap-3 text-sm text-zinc-600">
                            @foreach ([$users, $branches, $storage.' storage', $highlight] as $benefit)
                                <li class="flex gap-2"><flux:icon.check variant="micro" class="shrink-0 text-accent-content" />{{ $benefit }}</li>
                            @endforeach
                        </ul>
                        <flux:button href="#onboarding" class="mt-auto" icon:trailing="arrow-right"
                                     x-on:click="plan = '{{ $name }}'; price = {{ $monthly }}; ready = false">
                            Choose {{ $name }}
                        </flux:button>
                    </article>
                @endforeach
            </div>
            <flux:text class="mt-6">The first 100 paying companies keep their founding price for 24 months. Starting a trial doesn’t reserve a place.</flux:text>
            <flux:text class="mt-1">Plan limits and app bundles are examples for this preview.</flux:text>
        </div>
    </section>

    <section id="onboarding" class="mx-auto max-w-5xl px-6 py-16 lg:py-20">
        <p class="text-xs font-semibold tracking-[0.15em] text-accent-content uppercase">Onboarding demo</p>
        <h2 class="mt-4 text-4xl font-semibold tracking-tight sm:text-5xl">Make the workspace yours.</h2>
        <flux:text size="lg" class="mt-4">Try setup with sample details. Nothing is saved or charged.</flux:text>

        <div class="mt-9 grid overflow-hidden rounded-2xl border border-zinc-200 shadow-lg md:grid-cols-[2fr_3fr]">
            <aside class="bg-zinc-900 p-7 text-white sm:p-9">
                <p class="text-sm font-medium text-zinc-300">Your trial</p>
                <h3 class="mt-2 text-3xl font-semibold" x-text="plan"></h3>
                <p class="mt-2 text-zinc-200">Free for 3 months, then $<span x-text="price"></span>/month</p>
                <a href="#pricing" class="mt-3 inline-block text-sm font-medium text-accent hover:underline">Change plan</a>
                <div class="my-6 border-t border-white/20"></div>
                <div class="flex items-center justify-between gap-2">
                    <p class="font-medium">Your apps</p>
                    <a href="#apps" class="text-sm font-medium text-accent hover:underline">Edit apps</a>
                </div>
                <div class="mt-4 flex flex-wrap gap-2">
                    <span class="rounded-md bg-white/15 px-2 py-1 text-sm">Core</span>
                    <template x-for="app in selected" x-bind:key="app">
                        <span class="rounded-md bg-white/15 px-2 py-1 text-sm" x-text="app"></span>
                    </template>
                </div>
            </aside>

            <div class="min-w-0 p-7 sm:p-9">
                <form x-show="!ready" x-on:submit.prevent="ready = true">
                    <flux:heading size="xl">Workspace details</flux:heading>
                    <div class="mt-6">
                        <flux:input label="Company name" x-model="company" required maxlength="50" autocomplete="off" />
                    </div>
                    <p class="mt-2 text-sm wrap-anywhere text-zinc-600" x-text="address"></p>
                    <div class="mt-5">
                        <flux:input label="Workspace owner" x-model="owner" required maxlength="50" autocomplete="off" />
                    </div>
                    <flux:button type="submit" variant="primary" class="mt-7" icon:trailing="arrow-right"
                                 x-bind:disabled="!company.trim() || !owner.trim()">Preview my workspace</flux:button>
                </form>
                <div x-show="ready" style="display:none" aria-live="polite" class="wrap-anywhere">
                    <flux:icon.check-circle class="size-10 text-accent-content" />
                    <h3 class="mt-4 text-2xl font-semibold">Welcome, <span x-text="owner.trim()"></span>!</h3>
                    <p class="mt-3"><strong x-text="company.trim()"></strong> is ready in this preview.</p>
                    <p class="mt-1 text-sm text-zinc-600" x-text="address"></p>
                    <p class="mt-5 text-sm text-zinc-600">Next, try shipping your first order in the sample workspace below.</p>
                    <div class="mt-6 flex flex-wrap gap-2">
                        <flux:button href="#workspace" variant="primary">Open demo</flux:button>
                        <flux:button variant="ghost" x-on:click="ready = false">Edit details</flux:button>
                    </div>
                </div>
            </div>
        </div>
    </section>
</div>
