<div class="mx-auto max-w-5xl space-y-6 p-6 text-slate-900">
    <h1 class="text-2xl font-semibold">Orders</h1>
    <div class="flex flex-wrap items-end gap-4">
        <label>Search
            <input class="block rounded border p-2" wire:model.live.debounce.300ms="search" maxlength="60" type="search">
        </label>
        <label>Region
            <select class="block rounded border p-2" wire:model.live.number="filter">
                <option value="0">All regions</option>
                @foreach ($choices as $id => $label)
                    <option value="{{ $id }}">{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <label>Sort by
            <select class="block rounded border p-2" wire:model.live="sort">
                <option value="title">Title</option>
                <option value="amount">Amount</option>
            </select>
        </label>
    </div>
    <div class="grid gap-6 md:grid-cols-2">
        <section aria-label="Results">
            <ul class="divide-y divide-slate-200">
                @forelse ($rows as $row)
                    <li wire:key="order-{{ $row->id }}">
                        <button type="button" wire:click="select({{ $row->id }})"
                                class="flex w-full justify-between gap-4 rounded p-3 text-left hover:bg-slate-100">
                            <span>{{ $row->title }} · {{ $choices[$row->choiceId] }}</span>
                            <span class="tabular-nums">{{ $row->amount }}</span>
                        </button>
                    </li>
                @empty
                    <li class="py-4">No matching orders</li>
                @endforelse
            </ul>
            <nav aria-label="Pages" class="mt-4 flex justify-between">
                <button wire:click="$set('page', {{ $page - 1 }})" @disabled($page <= 1) class="disabled:opacity-40">Previous</button>
                <span>Page {{ $page }}</span>
                <button wire:click="$set('page', {{ $page + 1 }})" @disabled(count($rows) < 2 || $page >= 100) class="disabled:opacity-40">Next</button>
            </nav>
        </section>
        <form wire:submit="save" class="rounded-xl border border-slate-200 p-5">
            <h2 class="mb-4 font-semibold">Order #{{ $target }}</h2>
            <fieldset @disabled(!$editable) class="grid gap-3">
                <label>Title <input wire:model="title" class="block w-full rounded border p-2"></label>
                <label>Amount <input wire:model="amount" inputmode="decimal" class="block w-full rounded border p-2"></label>
                <label>Due date <input wire:model="due" type="date" class="block w-full rounded border p-2"></label>
                <label>Region
                    <select wire:model.number="choice" class="block w-full rounded border p-2">
                        @foreach ($choices as $id => $label)
                            <option value="{{ $id }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                @foreach ($errors->all() as $message)
                    <p role="alert" class="text-red-700">{{ $message }}</p>
                @endforeach
                @if ($editable)
                    <button type="submit" class="rounded bg-slate-900 px-4 py-2 text-white">Save order</button>
                @else
                    <p>Read only</p>
                @endif
            </fieldset>
        </form>
    </div>
</div>
