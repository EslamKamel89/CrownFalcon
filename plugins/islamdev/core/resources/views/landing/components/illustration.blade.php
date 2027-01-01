<svg aria-hidden="true" viewBox="0 0 620 500" width="620" class="pointer-events-none -mx-[5%] w-[110%] max-w-none">
    <defs>
        <pattern id="grid" width="44" height="26" patternUnits="userSpaceOnUse">
            <path d="M0 13 22 0 44 13 22 26Z" fill="none" stroke="var(--color-zinc-400)" stroke-width=".6"/>
            <circle cx="22" r="2" fill="var(--color-zinc-500)"/>
        </pattern>
        <radialGradient id="fade">
            <stop stop-color="white"/>
            <stop offset="1" stop-color="white" stop-opacity="0"/>
        </radialGradient>
        <mask id="field">
            <ellipse cx="310" cy="250" rx="375" ry="285" fill="url(#fade)"/>
        </mask>
        <linearGradient id="glass" x2="0.85" y2="1">
            <stop stop-color="color-mix(in oklab, var(--color-accent), white 48%)"/>
            <stop offset=".55" stop-color="var(--color-accent)"/>
            <stop offset="1" stop-color="var(--color-accent-content)"/>
        </linearGradient>
        <linearGradient id="rim">
            <stop stop-color="var(--color-accent)"/>
            <stop offset=".47" stop-color="var(--color-accent-content)"/>
            <stop offset=".5" stop-color="var(--color-accent)"/>
            <stop offset=".54" stop-color="var(--color-accent-content)"/>
            <stop offset="1" stop-color="color-mix(in oklab, var(--color-accent-content), var(--color-zinc-900) 30%)"/>
        </linearGradient>
        <linearGradient id="pearl">
            <stop stop-color="var(--color-zinc-300)"/>
            <stop offset=".48" stop-color="var(--color-zinc-100)"/>
            <stop offset=".55" stop-color="var(--color-zinc-300)"/>
            <stop offset="1" stop-color="var(--color-zinc-400)"/>
        </linearGradient>
        <filter id="shadow" x="-50%" y="-50%" width="200%" height="220%">
            <feDropShadow dx="0" dy="16" stdDeviation="13" flood-color="var(--color-zinc-900)" flood-opacity=".25"/>
        </filter>
        <path id="surface" d="M-145-12 -22-82Q0-94 22-82L145-12Q166 0 145 12L22 82Q0 94-22 82L-145 12Q-166 0-145-12Z"/>
        <path id="edge" d="M-155.5 0V19Q-155.5 26-145 31L-22 101Q0 113 22 101L145 31Q155.5 25 155.5 19V0Z"/>
        <g id="layer" filter="url(#shadow)">
            <use href="#edge" fill="url(#pearl)"/>
            <use href="#surface" fill="var(--color-zinc-50)" stroke="white" stroke-width="2"/>
            <use href="#surface" transform="scale(.9)" fill="var(--color-zinc-200)" stroke="var(--color-zinc-300)"/>
        </g>
        <g id="tile" filter="url(#shadow)">
            <rect x="-43" y="-38" width="86" height="86" rx="22" fill="url(#pearl)"/>
            <rect x="-43" y="-43" width="86" height="86" rx="22" fill="white" stroke="var(--color-zinc-100)" stroke-width="2"/>
        </g>
    </defs>
    <rect x="-80" y="-40" width="800" height="620" fill="url(#grid)" mask="url(#field)" opacity=".66"/>
    <g fill="none" stroke="var(--color-zinc-400)" stroke-width="2" stroke-dasharray="5 5">
        <path d="M125 118v61l175 103 188-110v-70M88 307l116 69 115-68 99 58 125-74"/>
        <path d="M310 234V74l66-39M311 332v107l-61 36"/>
    </g>
    <g fill="var(--color-accent)" stroke="white" stroke-width="3">
        <circle cx="125" cy="179" r="6"/><circle cx="488" cy="172" r="6"/>
        <circle cx="204" cy="376" r="6"/><circle cx="418" cy="366" r="6"/>
        <circle cx="376" cy="35" r="6"/><circle cx="250" cy="475" r="6"/>
    </g>
    <use href="#layer" x="310" y="309"/>
    <use href="#layer" x="310" y="250"/>
    <g transform="translate(310 186)" filter="url(#shadow)">
        <use href="#edge" fill="url(#rim)"/>
        <use href="#surface" fill="url(#glass)" stroke="var(--color-accent)" stroke-width="2"/>
        <use href="#surface" transform="scale(.93)" stroke="white" stroke-opacity=".38" fill="none"/>
        <g transform="matrix(2.35 1.35 -2.35 1.35 0 -51)">
            <path fill="white" d="M1 6h38L20 36l-5-9 9-14H6z"/>
            <path fill="white" fill-opacity=".65" d="M8 16h11l-5.5 8.5z"/>
        </g>
    </g>
    <g fill="none" stroke-width="3.4" stroke-linecap="round" stroke-linejoin="round">
        <g transform="translate(125 97) rotate(-10)">
            <use href="#tile"/>
            <g stroke="var(--color-zinc-700)">
                <circle r="21"/><ellipse rx="9" ry="21"/><path d="M-20-6h40m-40 12h40"/>
            </g>
        </g>
        <g transform="translate(488 83) rotate(10)">
            <use href="#tile"/>
            <g stroke="var(--color-zinc-700)">
                <circle cx="-6" cy="-8" r="9"/>
                <path d="M-22 17v-3q0-10 16-10t16 10v3M10-17a9 9 0 0 1 0 18m6 5q7 2 7 10"/>
            </g>
        </g>
        <g transform="translate(83 313) rotate(-10)">
            <use href="#tile"/>
            <path stroke="var(--color-accent)" d="M0-22 18-15V-2Q18 13 0 22Q-18 13-18-2V-15Z M-8 0l6 6L9-6"/>
        </g>
        <g transform="translate(532 309) rotate(9)">
            <use href="#tile"/>
            <path stroke="var(--color-accent)" d="M-16-17q0-4 4-4H6L17-10V17q0 4-4 4h-25q-4 0-4-4Z M6-21v11h11M-8-3H7M-8 5H7M-8 13H1"/>
        </g>
    </g>
</svg>
