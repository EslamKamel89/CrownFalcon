<?php

use Livewire\Component;

new class extends Component {};
?>

<section id="faq" class="mx-auto max-w-3xl border-t border-zinc-200 px-6 py-20">
    <div class="mb-8 flex flex-wrap items-center justify-between gap-3">
        <h2 class="text-3xl font-semibold tracking-tight">Frequently asked questions</h2>
        <button type="button" hidden wire:click="$js.toggleAnswers"
                class="cursor-pointer text-sm font-semibold text-accent-content hover:underline">
            Expand all
        </button>
    </div>
    @foreach ([
        'How do I get started?' => 'Choose a plan and start a free trial without a credit card. Your team, pages and posts stay in the same workspace when you move to a paid plan.',
        'Who can see my workspace?' => 'Each workspace has its own database and membership. Joining one workspace does not give anyone access to another.',
        'Do I need all 30 apps?' => 'Start with the tools your team uses today. Add more as your work changes. The plugin manager shows which other apps each one needs.',
        'Can I use the Blog module on its own?' => 'Blog publishes articles on your website. Enable Website first, then add Blog when you’re ready to share updates.',
    ] as $question => $answer)
        <details class="group border-t border-zinc-200 py-5">
            <summary class="flex cursor-pointer list-none items-center justify-between gap-4 text-lg font-semibold hover:text-accent-content">
                {{ $question }} <span aria-hidden="true" class="text-2xl text-accent-content group-open:rotate-45">+</span>
            </summary>
            <p class="mt-3 leading-7 text-zinc-600">{{ $answer }}</p>
        </details>
    @endforeach
</section>

<script>
    const answers = [...$wire.$el.querySelectorAll('details')];
    const button = $wire.$el.querySelector('button');

    function allOpen() {
        return answers.every(answer => answer.open);
    }

    $js('toggleAnswers', () => {
        const expand = !allOpen();
        answers.forEach(answer => answer.open = expand);
    });

    $wire.$el.addEventListener('toggle', () => {
        button.textContent = allOpen() ? 'Collapse all' : 'Expand all';
    }, true);
    button.hidden = false;
</script>
