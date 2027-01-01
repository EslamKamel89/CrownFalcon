@props(['title'])
<article>
    <svg aria-hidden="true" class="size-8 text-accent-content" viewBox="0 0 24 24" fill="none"
         stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
        {{ $icon }}
    </svg>
    <h3 class="mt-5 text-xl font-semibold tracking-tight">{{ $title }}</h3>
    <p class="mt-2 leading-7 text-zinc-600">{{ $slot }}</p>
</article>
