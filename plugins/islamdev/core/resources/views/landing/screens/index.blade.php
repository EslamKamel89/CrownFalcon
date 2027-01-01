<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="motion-safe:scroll-smooth">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ config('app.name') }} — Business Operating System</title>
    <meta name="description" content="Run sales, inventory, manufacturing, finance and your team from one private workspace with 30 connected business tools.">
    @fonts
    @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
        @vite('resources/css/app.css')
    @endif
</head>
<body id="top" class="bg-white text-zinc-900 antialiased">
    <header class="border-b border-zinc-200">
        <div class="mx-auto flex max-w-7xl items-center justify-between gap-4 px-6 py-5 lg:px-12">
            <x-core::landing.components.brand />
            <nav aria-label="Main" class="hidden items-center gap-5 lg:gap-9 text-[15px] font-medium text-zinc-600 md:flex">
                <a class="hover:text-accent-content" href="#apps">Apps</a>
                <a class="hover:text-accent-content" href="#pricing">Pricing</a>
                <a class="hover:text-accent-content" href="#onboarding">Setup</a>
                <a class="hover:text-accent-content" href="#workspace">Workspace</a>
                <a class="hover:text-accent-content" href="#faq">FAQ</a>
            </nav>
            <flux:button href="#pricing" variant="primary">See pricing</flux:button>
        </div>
    </header>

    <main>
        <section class="overflow-hidden border-b border-zinc-200 bg-linear-to-br from-white via-accent/5 to-accent/15">
            <div class="mx-auto grid max-w-7xl items-center px-6 pt-14 md:grid-cols-2 md:py-14 lg:px-12 lg:py-16">
                <div class="relative z-10">
                    <p class="flex items-center gap-3 text-xs font-semibold tracking-[0.15em] text-accent-content uppercase">
                        <span class="h-0.5 w-7 bg-accent"></span>Business Operating System
                    </p>
                    <h1 class="mt-6 text-[clamp(2.35rem,10.8vw,4.9rem)] leading-[1.05] font-semibold tracking-[-0.06em] md:text-[clamp(2.5rem,5.55vw,4.9rem)]">
                        Your business.<br>
                        <span class="text-accent-content">One workspace.</span>
                    </h1>
                    <p class="mt-6 max-w-md text-lg leading-relaxed text-zinc-600 lg:text-xl">
                        Follow a sale from the first conversation to the factory floor, through delivery and into your books. Your whole team works from the same records.
                    </p>
                    <div class="mt-9 flex flex-wrap items-center gap-6 sm:gap-8">
                        <flux:button variant="primary" href="#apps" icon:trailing="arrow-down">Explore 30 apps</flux:button>
                        <flux:button variant="ghost" href="#workspace" icon="play-circle">Try the demo</flux:button>
                    </div>
                </div>
                <x-core::landing.components.illustration />
            </div>
        </section>

        <livewire:core::landing.livewire.setup />
        <livewire:core::landing.livewire.workspace />

        <section id="platform" class="mx-auto max-w-7xl px-6 py-16 lg:px-12">
            <h2 class="sr-only">Platform features</h2>
            <div class="grid gap-10 md:grid-cols-3 lg:gap-20">
                <x-core::landing.components.feature title="Private by design">
                    <x-slot:icon>
                        <path d="M12 2 3.5 5v6c0 5 4 9 8.5 11 4.5-2 8.5-6 8.5-11V5zM8 12l3 3 5-6"/>
                    </x-slot:icon>
                    Each business gets its own database. Your team’s records stay separate from other workspaces.
                </x-core::landing.components.feature>
                <x-core::landing.components.feature title="Connected operations">
                    <x-slot:icon>
                        <rect x="3" y="3" width="7" height="7" rx="1.5"/>
                        <rect x="3" y="14" width="7" height="7" rx="1.5"/>
                        <rect x="14" y="14" width="7" height="7" rx="1.5"/>
                        <path d="M17.5 3v7M14 6.5h7"/>
                    </x-slot:icon>
                    Turn a quote into an order. Let the warehouse see what to ship and finance see what to invoice.
                </x-core::landing.components.feature>
                <x-core::landing.components.feature title="Built for teams">
                    <x-slot:icon>
                        <circle cx="9" cy="8" r="4"/>
                        <path d="M2 21v-2a5 5 0 0 1 5-5h4a5 5 0 0 1 5 5v2M16 4a4 4 0 0 1 0 8m2 2a5 5 0 0 1 4 5v2"/>
                    </x-slot:icon>
                    Give a cashier access to the register, a planner access to production and a bookkeeper access to invoices.
                </x-core::landing.components.feature>
            </div>
        </section>

        <livewire:core::landing.livewire.faq />
    </main>
    <footer class="border-t border-zinc-200">
        <div class="mx-auto flex max-w-7xl items-center justify-between gap-4 px-6 py-8 lg:px-12">
            <x-core::landing.components.brand />
            <a class="shrink-0 text-sm font-medium hover:text-accent-content" href="#top">Back to top ↑</a>
        </div>
    </footer>
    @fluxScripts
</body>
</html>
