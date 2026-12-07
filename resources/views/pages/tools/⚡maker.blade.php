<?php

use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new
#[Title('Free Online Crossword Maker')]
#[Layout('layouts.public')]
class extends Component {};
?>

<div>
    @php
        $makerDescription = __('Free online crossword maker. Design standard 15×15 grids, 5×5 minis, diamond puzzles, or custom shapes with automatic symmetry, numbering, clue libraries, and .ipuz/.puz/.jpz/PDF export.');

        $faqs = [
            [
                'q' => __('Is the online crossword maker free?'),
                'a' => __('Yes. Designing grids, writing clues, publishing puzzles, and exporting to .ipuz, .puz, .jpz, and PDF are free. You can even start your first puzzle without creating an account.'),
            ],
            [
                'q' => __('What grid sizes and puzzle shapes can I make?'),
                'a' => __('You can build anything from 3×3 or 5×5 minis up to 21×21 Sunday grids (and custom sizes up to 40×40), including standard symmetric grids, diamond puzzles, barred crosswords, and freestyle shapes with void cells.'),
            ],
            [
                'q' => __('Does the crossword maker handle numbering and symmetry automatically?'),
                'a' => __('Yes. Standard puzzles mirror black squares with 180-degree rotational symmetry automatically, and cell numbers update in real time as you place blocks or bars.'),
            ],
            [
                'q' => __('Can I import or export standard crossword files?'),
                'a' => __('Yes. Import existing .ipuz, .puz, or .jpz files to keep editing, and export your finished puzzle to .ipuz, .puz, .jpz, or printable PDF anytime.'),
            ],
            [
                'q' => __('Can I publish my crossword for friends to solve online?'),
                'a' => __('Yes. Every puzzle you publish gets its own web solver page with auto-save and mobile support, plus an optional embeddable player for blogs and newsletters.'),
            ],
        ];
    @endphp

    <x-seo-meta
        title="Free Online Crossword Maker"
        :canonical="route('tools.maker')"
        :description="$makerDescription"
    />

    @push('head_meta')
        @php
            $toolJsonLd = [
                '@context' => 'https://schema.org',
                '@type' => 'SoftwareApplication',
                'name' => __('Crossword Maker'),
                'url' => route('tools.maker'),
                'applicationCategory' => 'DesignApplication',
                'operatingSystem' => 'Web browser',
                'description' => $makerDescription,
                'isAccessibleForFree' => true,
                'offers' => ['@type' => 'Offer', 'price' => '0', 'priceCurrency' => 'USD'],
                'featureList' => ['Automatic 180-degree rotational symmetry', 'Real-time grid numbering', 'Standard, Diamond, and Freestyle grids', 'Curated grid templates', '.ipuz, .puz, .jpz, and PDF export'],
                'publisher' => ['@type' => 'Organization', 'name' => config('app.name'), 'url' => url('/')],
            ];

            $faqJsonLd = [
                '@context' => 'https://schema.org',
                '@type' => 'FAQPage',
                'mainEntity' => collect($faqs)->map(fn ($faq) => [
                    '@type' => 'Question',
                    'name' => $faq['q'],
                    'acceptedAnswer' => ['@type' => 'Answer', 'text' => $faq['a']],
                ])->all(),
            ];

            $breadcrumbJsonLd = [
                '@context' => 'https://schema.org',
                '@type' => 'BreadcrumbList',
                'itemListElement' => [
                    ['@type' => 'ListItem', 'position' => 1, 'name' => config('app.name'), 'item' => url('/')],
                    ['@type' => 'ListItem', 'position' => 2, 'name' => __('Crossword Maker'), 'item' => route('tools.maker')],
                ],
            ];
        @endphp
        <script type="application/ld+json">{!! json_encode($toolJsonLd, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>
        <script type="application/ld+json">{!! json_encode($faqJsonLd, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>
        <script type="application/ld+json">{!! json_encode($breadcrumbJsonLd, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>
    @endpush

    <div class="mx-auto max-w-3xl py-8">
        <header class="text-center">
            <h1 class="text-3xl font-bold tracking-tight sm:text-4xl">{{ __('Free Online Crossword Maker') }}</h1>
            <p class="mt-3 text-ink-faint">{{ __('Pick a puzzle shape, choose a grid size or starter template, and start building in the visual crossword editor — no sign-up required for your first puzzle.') }}</p>
        </header>

        <div class="mt-10 rounded-2xl border border-line dark:border-zinc-800 bg-panel dark:bg-zinc-900/40 p-6 sm:p-8">
            <livewire:welcome-builder />
        </div>

        {{-- Puzzle formats supported --}}
        <h2 class="mt-10 text-xl font-bold tracking-tight">{{ __('Built for every kind of crossword') }}</h2>
        <div class="mt-4 grid gap-4 sm:grid-cols-3">
            <div class="rounded-xl border border-line dark:border-zinc-800 bg-panel dark:bg-zinc-900/40 p-5">
                <p class="font-semibold text-ink">{{ __('Minis & Sundays') }}</p>
                <p class="mt-1 text-sm text-ink-faint">{{ __('Start with curated 5×5, 7×7, 15×15, or 21×21 templates, or build your own symmetric block layout from scratch.') }}</p>
            </div>
            <div class="rounded-xl border border-line dark:border-zinc-800 bg-panel dark:bg-zinc-900/40 p-5">
                <p class="font-semibold text-ink">{{ __('Diamonds & Barred') }}</p>
                <p class="mt-1 text-sm text-ink-faint">{{ __('Craft diamond grids, cryptic-style barred puzzles, shaded cells, circles, and irregular shapes with void cells.') }}</p>
            </div>
            <div class="rounded-xl border border-line dark:border-zinc-800 bg-panel dark:bg-zinc-900/40 p-5">
                <p class="font-semibold text-ink">{{ __('Word & Clue Lookup') }}</p>
                <p class="mt-1 text-sm text-ink-faint">{{ __('Get fill suggestions ranked by word quality and browse community clues whenever you want fresh wordplay.') }}</p>
            </div>
        </div>

        {{-- How it works --}}
        <h2 class="mt-10 text-xl font-bold tracking-tight">{{ __('How to make a crossword online') }}</h2>
        <ol class="mt-4 space-y-3">
            <li class="flex gap-3">
                <span class="flex size-6 shrink-0 items-center justify-center rounded-full bg-amber-500/15 text-sm font-bold text-amber-600 dark:text-amber-500">1</span>
                <span class="text-sm text-ink-muted">{{ __('Choose Standard, Diamond, or Freestyle above, set your grid dimensions, and pick an optional template.') }}</span>
            </li>
            <li class="flex gap-3">
                <span class="flex size-6 shrink-0 items-center justify-center rounded-full bg-amber-500/15 text-sm font-bold text-amber-600 dark:text-amber-500">2</span>
                <span class="text-sm text-ink-muted">{{ __('Fill the grid and write your clues in the visual editor with automatic symmetry and numbering.') }}</span>
            </li>
            <li class="flex gap-3">
                <span class="flex size-6 shrink-0 items-center justify-center rounded-full bg-amber-500/15 text-sm font-bold text-amber-600 dark:text-amber-500">3</span>
                <span class="text-sm text-ink-muted">{{ __('Publish online for solvers or export to .ipuz, .puz, .jpz, or printable PDF.') }}</span>
            </li>
        </ol>

        {{-- FAQ --}}
        <h2 class="mt-10 text-xl font-bold tracking-tight">{{ __('Frequently asked questions') }}</h2>
        <div class="mt-4 divide-y divide-line-soft rounded-xl border border-line dark:border-zinc-800 bg-panel dark:bg-zinc-900/40">
            @foreach ($faqs as $faq)
                <details class="group p-5">
                    <summary class="flex cursor-pointer list-none items-center justify-between text-sm font-semibold text-ink marker:hidden">
                        {{ $faq['q'] }}
                        <svg class="size-4 shrink-0 text-ink-faint transition group-open:rotate-180" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="m19.5 8.25-7.5 7.5-7.5-7.5" /></svg>
                    </summary>
                    <p class="mt-2 text-sm text-ink-faint">{{ $faq['a'] }}</p>
                </details>
            @endforeach
        </div>

        {{-- Related tools --}}
        <div class="mt-8 rounded-xl border border-line dark:border-zinc-800 bg-panel dark:bg-zinc-900/40 p-5 text-center">
            <p class="text-xs font-semibold uppercase tracking-wider text-ink-faint">{{ __('More free crossword tools') }}</p>
            <div class="mt-3 flex flex-wrap justify-center gap-x-5 gap-y-2 text-sm font-medium">
                <a href="{{ route('tools.convert') }}" wire:navigate class="text-amber-ink hover:underline">{{ __('File Converter') }}</a>
                <a href="{{ route('tools.pdf') }}" wire:navigate class="text-amber-ink hover:underline">{{ __('PDF Printer') }}</a>
                <a href="{{ route('tools.validate') }}" wire:navigate class="text-amber-ink hover:underline">{{ __('File Validator') }}</a>
            </div>
        </div>
    </div>
</div>