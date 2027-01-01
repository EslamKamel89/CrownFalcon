<?php

use Livewire\Component;

new class extends Component {};
?>

<section id="workspace" class="bg-zinc-900 px-5 py-16 text-white sm:px-10 lg:py-20"
         x-data="{
             panel: 'Orders',
             shipped: false,
             title: 'A new home for our studio',
             story: 'Our doors are open. Join us on Friday for a tour of our new design space and a first look at the summer collection.',
             published: null
         }">
    <div class="mx-auto max-w-5xl">
        <p class="text-xs font-semibold tracking-[0.15em] text-accent uppercase">Interactive demo</p>
        <h2 class="mt-4 text-4xl font-semibold tracking-tight sm:text-5xl">Step inside a workspace.</h2>
        <p class="mt-4 max-w-2xl text-lg text-zinc-300">
            Ship an order at Northwind Studio and watch inventory change. Then explore its team or publish a story to the studio website.
        </p>

        <div class="mt-9 overflow-hidden rounded-2xl bg-white text-zinc-900 shadow-2xl">
            <div class="flex items-center justify-between gap-3 border-b border-zinc-200 px-5 py-4">
                <div class="flex items-center gap-3 font-semibold">
                    <span aria-hidden="true" class="grid size-9 place-items-center rounded-xl bg-accent text-accent-foreground">N</span>
                    Northwind Studio
                </div>
                <span class="rounded-full bg-accent/10 px-3 py-1 text-xs font-semibold text-accent-content">Demo</span>
            </div>
            <div class="grid md:grid-cols-[12rem_1fr]">
                <div role="group" aria-label="Workspace tools" class="flex flex-wrap gap-1 bg-zinc-50 p-3 md:flex-col md:p-5">
                    @foreach (['Orders', 'Website', 'Blog', 'Team'] as $tool)
                        <button type="button" x-on:click="panel = '{{ $tool }}'" x-bind:aria-pressed="panel === '{{ $tool }}'"
                                class="cursor-pointer rounded-lg px-2 py-2.5 text-left text-sm font-semibold text-zinc-600 hover:bg-zinc-200 aria-pressed:bg-accent/10 aria-pressed:text-accent-content max-md:flex-1 max-md:text-center">
                            {{ $tool }}
                        </button>
                    @endforeach
                </div>

                <div class="min-w-0 p-5 sm:p-8">
                    <div x-show="panel === 'Orders'">
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <flux:heading size="xl">Order #1042</flux:heading>
                            <flux:badge><span aria-live="polite" x-text="shipped ? 'Shipped' : 'Ready to ship'">Ready to ship</span></flux:badge>
                        </div>
                        <flux:text class="mt-2">Haven Interiors · 12 oak stools</flux:text>
                        <div class="my-7 grid gap-5 sm:grid-cols-3">
                            <div>
                                <flux:text>Order value</flux:text>
                                <flux:heading size="xl">$1,440</flux:heading>
                            </div>
                            <div>
                                <flux:text>On hand</flux:text>
                                <flux:heading size="xl"><span x-text="shipped ? '36 stools' : '48 stools'">48 stools</span></flux:heading>
                            </div>
                            <div>
                                <flux:text>Invoicing</flux:text>
                                <flux:heading size="xl"><span x-text="shipped ? 'Ready to invoice' : 'Awaiting shipment'">Awaiting shipment</span></flux:heading>
                            </div>
                        </div>
                        <flux:separator />
                        <div class="mt-6 flex flex-wrap items-center gap-4">
                            <flux:button variant="primary" icon="truck" x-on:click="shipped = true" x-bind:disabled="shipped">Ship order</flux:button>
                            <flux:button variant="ghost" x-on:click="shipped = false">Reset order</flux:button>
                        </div>
                    </div>

                    <div x-show="panel === 'Website'" style="display:none">
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <h3 class="text-xl font-semibold tracking-tight">Website preview</h3>
                            <button type="button" x-on:click="panel = 'Blog'" class="cursor-pointer text-sm font-semibold text-accent-content hover:underline">
                                Edit blog post →
                            </button>
                        </div>
                        <div class="mt-5 overflow-hidden rounded-xl border border-zinc-200">
                            <div class="relative isolate overflow-hidden bg-zinc-100 px-6 py-10 text-zinc-900 sm:py-14">
                                <svg aria-hidden="true" viewBox="0 0 400 220" preserveAspectRatio="xMaxYMax slice" class="absolute inset-y-0 right-0 -z-10 h-full w-1/2">
                                    <circle cx="298" cy="79" r="55" fill="var(--color-accent)"/>
                                    <path fill="var(--color-zinc-300)" d="M0 220 Q145 35 260 140 T450 120V220Z"/>
                                    <path fill="var(--color-zinc-500)" d="M75 220 Q158 177 232 181 T400 90V220Z"/>
                                    <path fill="var(--color-zinc-800)" d="M130 220Q232 196 286 155T400 132V220Z"/>
                                </svg>
                                <p class="text-xs font-semibold tracking-widest uppercase">Northwind</p>
                                <p class="mt-3 max-w-[55%] font-serif text-3xl leading-tight sm:text-4xl">Design rooted in nature.</p>
                            </div>
                            <article class="p-6 wrap-anywhere" aria-live="polite">
                                <p class="text-xs font-semibold tracking-widest text-zinc-500 uppercase">Studio journal</p>
                                <h4 class="mt-2 text-xl font-semibold" x-text="published?.title ?? 'From the coast to the drawing board'">From the coast to the drawing board</h4>
                                <p class="mt-2 whitespace-pre-line text-zinc-600" x-text="published?.story ?? 'Our spring palette began with sea glass, pale sand and a sketchbook full of greens.'">Our spring palette began with sea glass, pale sand and a sketchbook full of greens.</p>
                            </article>
                        </div>
                    </div>

                    <form x-show="panel === 'Blog'" style="display:none"
                          x-on:submit.prevent="published = { title: title.trim(), story: story.trim() }; panel = 'Website'">
                        <h3 class="text-xl font-semibold tracking-tight">Edit blog post</h3>
                        <label class="mt-5 block text-sm font-medium" for="demo-title">Title</label>
                        <input id="demo-title" x-model="title" maxlength="80" required class="mt-2 w-full rounded-lg border border-zinc-300 p-3">
                        <label class="mt-4 block text-sm font-medium" for="demo-story">Story</label>
                        <textarea id="demo-story" x-model="story" maxlength="500" rows="5" required class="mt-2 w-full rounded-lg border border-zinc-300 p-3"></textarea>
                        <flux:button type="submit" variant="primary" class="mt-4" x-bind:disabled="!title.trim() || !story.trim()">
                            Publish to demo site
                        </flux:button>
                    </form>

                    <div x-show="panel === 'Team'" style="display:none">
                        <h3 class="text-xl font-semibold tracking-tight">Team members</h3>
                        <ul class="mt-4 divide-y divide-zinc-200">
                            @foreach ([
                                ['Maya Chen', 'Owner', 'Manages the workspace and team access'],
                                ['Omar Ali', 'Editor', 'Writes and publishes journal posts'],
                                ['Lina Cruz', 'Designer', 'Updates the studio’s website pages'],
                            ] as [$name, $role, $access])
                                <li class="flex items-center justify-between gap-4 py-5">
                                    <div>
                                        <p class="font-semibold">{{ $name }}</p>
                                        <p class="mt-1 text-sm text-zinc-600">{{ $access }}</p>
                                    </div>
                                    <span class="rounded-full bg-accent/10 px-3 py-1 text-sm">{{ $role }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                </div>
            </div>
        </div>
        <p class="mt-5 text-sm text-zinc-300">Only you can see your edits. Refresh the page to reset the demo.</p>
    </div>
</section>
