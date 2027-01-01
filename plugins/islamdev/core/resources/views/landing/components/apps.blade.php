@php
    $groups = [
        'Sales' => [
            ['CRM', 'funnel', 'Track leads and plan the next conversation.'],
            ['Contacts', 'identification', 'Find the people behind each customer or supplier.'],
            ['Partners', 'users', 'Keep customer and vendor records together.'],
            ['Sales', 'presentation-chart-line', 'Turn accepted quotations into sales orders.'],
            ['Point of Sale', 'building-storefront', 'Take orders and print receipts at the counter.'],
        ],
        'Operations' => [
            ['Products', 'cube', 'Organize products, variants and prices.'],
            ['Inventory', 'archive-box', 'Track stock as it moves between warehouses.'],
            ['Barcode', 'qr-code', 'Scan items as they arrive or leave.'],
            ['Manufacturing', 'cog-6-tooth', 'Plan materials and send work orders to the shop floor.'],
            ['Maintenance', 'wrench', 'Schedule equipment service and track repairs.'],
        ],
        'Finance' => [
            ['Purchases', 'shopping-cart', 'Compare vendor quotes and place orders.'],
            ['Invoices', 'document-currency-dollar', 'Bill customers and follow outstanding balances.'],
            ['Payments', 'credit-card', 'Track incoming and outgoing payments.'],
            ['Accounts', 'book-open', 'Set up the chart of accounts, journals and currencies.'],
            ['Accounting', 'calculator', 'Post entries, close periods and review financial reports.'],
        ],
        'People' => [
            ['Recruitments', 'briefcase', 'Move candidates from application to offer.'],
            ['Employees', 'user-group', 'Manage staff profiles and departments.'],
            ['Time Off', 'calendar-days', 'Review leave requests and available balances.'],
            ['Projects', 'clipboard-document-check', 'Assign tasks and follow deadlines.'],
            ['Timesheets', 'clock', 'Record the hours spent on each project.'],
        ],
        'Collaboration' => [
            ['Website', 'globe-alt', 'Create public pages for your business.'],
            ['Blogs', 'pencil-square', 'Publish articles and company updates.'],
            ['Chatter', 'chat-bubble-left-right', 'Discuss decisions alongside the records they affect.'],
            ['Full Calendar', 'calendar', 'See upcoming work in a calendar.'],
            ['Analytics', 'chart-bar', 'Review performance across your business.'],
        ],
        'Administration' => [
            ['Fields', 'adjustments-horizontal', 'Capture details specific to your work.'],
            ['Table Views', 'table-cells', 'Choose the columns your team needs.'],
            ['Security', 'shield-check', 'Control access with roles and permissions.'],
            ['Plugin Manager', 'squares-plus', 'Manage apps and their dependencies.'],
            ['Support', 'lifebuoy', 'Find guidance and help for your workspace.'],
        ],
    ];
@endphp

<section id="apps" aria-labelledby="apps-title" class="mx-auto max-w-7xl px-6 py-16 lg:px-12" x-data="{ group: 'Sales' }">
    <h2 id="apps-title" class="text-4xl font-semibold tracking-tight sm:text-5xl">30 apps. One connected business.</h2>
    <flux:text size="lg" class="mt-4">Choose the apps you want in your sample workspace. You can change them at any time.</flux:text>

    <div class="mt-9 grid items-start gap-6 md:grid-cols-[14rem_1fr] lg:gap-16">
        <div role="group" aria-label="App categories" class="flex flex-wrap gap-1 md:flex-col">
            @foreach (array_keys($groups) as $category)
                <flux:button variant="ghost" class="justify-start! aria-pressed:bg-accent! aria-pressed:text-accent-foreground!"
                             x-bind:aria-pressed="group === '{{ $category }}'" x-on:click="group = '{{ $category }}'">
                    {{ $category }}
                </flux:button>
            @endforeach
        </div>
        <div aria-live="polite">
            @foreach ($groups as $category => $apps)
                <ul x-show="group === '{{ $category }}'" @if (!$loop->first) style="display:none" @endif
                    class="divide-y divide-zinc-200">
                    @foreach ($apps as [$name, $icon, $description])
                        <li>
                            <label class="flex cursor-pointer items-center gap-4 py-4">
                                <span class="rounded-xl bg-accent/10 p-3 text-accent-content">
                                    <flux:icon :name="$icon" />
                                </span>
                                <span class="flex-1">
                                    <span class="block font-semibold">{{ $name }}</span>
                                    <span class="block text-sm text-zinc-600">{{ $description }}</span>
                                </span>
                                <input type="checkbox" aria-label="{{ $name }}" value="{{ $name }}"
                                       x-bind:checked="selected.includes($el.value)"
                                       x-bind:disabled="$el.value === 'Website' && apps.includes('Blogs')"
                                       x-on:change="toggleApp($el.value)"
                                       class="size-5 cursor-pointer accent-accent disabled:cursor-not-allowed">
                            </label>
                        </li>
                    @endforeach
                </ul>
            @endforeach
        </div>
    </div>
    <div class="mt-6 flex flex-wrap items-center justify-between gap-5 rounded-xl bg-zinc-50 p-5">
        <div class="min-w-0 flex-1 basis-64" aria-live="polite">
            <p class="font-semibold" x-text="selected.length + ' selected'"></p>
            <p class="mt-1 text-sm text-zinc-600" x-text="selected.join(' · ') || 'Start with the core workspace and add apps later.'"></p>
            <p x-show="apps.includes('Blogs')" style="display:none" class="mt-1 text-sm text-accent-content">Blogs includes Website for publishing.</p>
        </div>
        <flux:button href="#pricing" variant="primary" icon:trailing="arrow-right">Compare plans</flux:button>
    </div>
</section>
