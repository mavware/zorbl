<?php

use App\Services\CrosswordFileInspector;
use CrosswordBuilder\CrosswordIO\Crossword;
use CrosswordBuilder\CrosswordIO\Exceptions\IpuzImportException;
use CrosswordBuilder\CrosswordIO\Exceptions\JpzImportException;
use CrosswordBuilder\CrosswordIO\Exceptions\PdfImportException;
use CrosswordBuilder\CrosswordIO\Exceptions\PuzImportException;
use CrosswordBuilder\CrosswordIO\ImportDetector;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

new
#[Title('Free Crossword File Validator & Inspector')]
#[Layout('layouts.public')]
class extends Component {
    use WithFileUploads;

    public $file;

    public string $error = '';

    public bool $fileLoaded = false;

    public string $detectedFormat = '';

    /** @var array<int, array<int, mixed>> */
    public array $previewGrid = [];

    /** @var array<string, mixed>|null */
    public ?array $previewStyles = null;

    /** @var array<string, mixed>|null */
    public ?array $report = null;

    public function updatedFile(): void
    {
        $this->validate([
            'file' => ['required', 'file', 'max:5120'],
        ]);

        $this->error = '';
        $this->fileLoaded = false;
        $this->report = null;
        $this->previewGrid = [];
        $this->previewStyles = null;

        try {
            $contents = file_get_contents($this->file->getRealPath());
            $ext = strtolower($this->file->getClientOriginalExtension());
            $data = app(ImportDetector::class)->import($contents, $ext);
            $crossword = Crossword::fromArray($data);

            $this->detectedFormat = match ($ext) {
                'puz' => 'Across Lite (.puz)',
                'jpz' => 'Crossword Compiler (.jpz)',
                'ipuz', 'json' => 'iPuz (.ipuz)',
                'pdf' => 'PDF (.pdf)',
                default => __('Unknown'),
            };

            $this->previewGrid = $crossword->grid;
            $this->previewStyles = $crossword->styles;
            $this->report = app(CrosswordFileInspector::class)->inspect($crossword);
            $this->fileLoaded = true;
        } catch (IpuzImportException|PuzImportException|JpzImportException|PdfImportException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function resetValidator(): void
    {
        $this->reset(['file', 'error', 'fileLoaded', 'detectedFormat', 'previewGrid', 'previewStyles', 'report']);
    }
}
?>

<div>
    @php
        $validatorDescription = __('Free online crossword file validator and inspector. Check .puz, .jpz, and .ipuz puzzles for symmetry, clue completeness, unchecked squares, connectivity, word lengths, and export compatibility.');

        $faqs = [
            [
                'q' => __('What does the crossword file validator check?'),
                'a' => __('It parses your .puz, .jpz, .ipuz, or .pdf puzzle and checks fill completeness, missing or orphan clues, 180-degree rotational symmetry, grid connectivity, unchecked squares, short entries under 3 letters, and export compatibility.'),
            ],
            [
                'q' => __('Which file formats can I inspect?'),
                'a' => __('You can upload Across Lite (.puz), Crossword Compiler (.jpz), open-standard iPuz (.ipuz / .json), or .pdf puzzle files.'),
            ],
            [
                'q' => __('Why check .puz and .jpz compatibility?'),
                'a' => __('Some puzzle features like void cells, barred borders, or Unicode characters are supported in .ipuz but cannot be represented without loss in .puz or .jpz. The validator flags those before you send files to solvers or editors.'),
            ],
            [
                'q' => __('Is my uploaded crossword stored or published?'),
                'a' => __('No. Your file is inspected transiently in memory to produce the report and is never published, shared, or tied to an account.'),
            ],
            [
                'q' => __('What is an unchecked square?'),
                'a' => __('An unchecked square is a white letter cell that belongs to only an Across entry or only a Down entry rather than crossing in both directions. Standard American crosswords require every white square to be checked.'),
            ],
        ];
    @endphp

    <x-seo-meta
        title="Free Crossword File Validator & Inspector"
        :canonical="route('tools.validate')"
        :description="$validatorDescription"
    />

    @push('head_meta')
        @php
            $toolJsonLd = [
                '@context' => 'https://schema.org',
                '@type' => 'SoftwareApplication',
                'name' => __('Crossword File Validator & Inspector'),
                'url' => route('tools.validate'),
                'applicationCategory' => 'UtilitiesApplication',
                'operatingSystem' => 'Web browser',
                'description' => $validatorDescription,
                'isAccessibleForFree' => true,
                'offers' => ['@type' => 'Offer', 'price' => '0', 'priceCurrency' => 'USD'],
                'featureList' => ['.puz validator', '.ipuz validator', '.jpz validator', 'Symmetry and connectivity checks', 'Clue completeness audit'],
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
                    ['@type' => 'ListItem', 'position' => 2, 'name' => __('Crossword File Validator'), 'item' => route('tools.validate')],
                ],
            ];
        @endphp
        <script type="application/ld+json">{!! json_encode($toolJsonLd, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>
        <script type="application/ld+json">{!! json_encode($faqJsonLd, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>
        <script type="application/ld+json">{!! json_encode($breadcrumbJsonLd, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>
    @endpush

    <div class="mx-auto max-w-3xl py-8">
        <header class="text-center">
            <h1 class="text-3xl font-bold tracking-tight sm:text-4xl">{{ __('Crossword File Validator & Inspector') }}</h1>
            <p class="mt-3 text-ink-faint">{{ __('Audit .puz, .jpz, and .ipuz puzzle files for grid symmetry, clue completeness, connectivity, word lengths, and cross-format compatibility.') }}</p>
        </header>

        <div class="mt-10 rounded-xl border border-line dark:border-zinc-800 bg-panel dark:bg-zinc-900/40 p-6 sm:p-8">
            @if (! $fileLoaded || $report === null)
                <div class="space-y-4">
                    <flux:heading size="lg">{{ __('Upload a puzzle file to inspect') }}</flux:heading>
                    <flux:text class="text-ink-muted">
                        {{ __('Supported formats: .puz (Across Lite), .jpz (Crossword Compiler), .ipuz / .json (iPuz), .pdf') }}
                    </flux:text>

                    <div>
                        <flux:input type="file" wire:model="file" accept=".ipuz,.json,.puz,.jpz,.pdf" />
                        <flux:error name="file" />
                    </div>

                    <div wire:loading wire:target="file" class="flex items-center gap-2 text-sm text-ink-muted">
                        <flux:icon.arrow-path class="h-4 w-4 animate-spin" />
                        {{ __('Inspecting puzzle…') }}
                    </div>

                    @if ($error)
                        <div class="rounded-lg border border-red-800 bg-red-950/50 p-4">
                            <flux:text class="text-red-400">{{ $error }}</flux:text>
                        </div>
                    @endif
                </div>
            @else
                <div class="space-y-6">
                    {{-- Header & Status --}}
                    <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                        <div class="flex items-start gap-4">
                            <x-grid-thumbnail
                                :grid="$previewGrid"
                                :styles="$previewStyles"
                                :width="$report['width']"
                                :height="$report['height']"
                                :cell-size="5"
                                :max-width="84"
                            />
                            <div>
                                <div class="flex flex-wrap items-center gap-2">
                                    <flux:heading size="lg">{{ $report['title'] }}</flux:heading>
                                    @if ($report['status'] === 'valid')
                                        <flux:badge color="emerald" size="sm">{{ __('Valid & Complete') }}</flux:badge>
                                    @elseif ($report['status'] === 'warnings')
                                        <flux:badge color="amber" size="sm">{{ __('Valid with Warnings') }}</flux:badge>
                                    @else
                                        <flux:badge color="red" size="sm">{{ __('Issues Found') }}</flux:badge>
                                    @endif
                                </div>
                                <flux:text class="mt-1 text-ink-muted">
                                    {{ $detectedFormat }} · {{ $report['width'] }}×{{ $report['height'] }}
                                    @if ($report['author'])
                                        · {{ __('by :author', ['author' => $report['author']]) }}
                                    @endif
                                </flux:text>
                                @if ($report['copyright'])
                                    <flux:text size="sm" class="mt-0.5 text-ink-faint">{{ $report['copyright'] }}</flux:text>
                                @endif
                            </div>
                        </div>
                        <flux:button variant="ghost" size="sm" icon="x-mark" wire:click="resetValidator">
                            {{ __('Clear') }}
                        </flux:button>
                    </div>

                    @if ($report['issues'] !== [])
                        <div class="rounded-lg border border-red-800/70 bg-red-950/30 p-4">
                            <p class="text-sm font-semibold text-red-400">{{ __('Issues') }}</p>
                            <ul class="mt-2 list-inside list-disc space-y-1 text-sm text-red-300">
                                @foreach ($report['issues'] as $issue)
                                    <li>{{ $issue }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    @if ($report['warnings'] !== [])
                        <div class="rounded-lg border border-amber-700/60 bg-amber-950/20 p-4">
                            <p class="text-sm font-semibold text-amber-400">{{ __('Editorial Warnings') }}</p>
                            <ul class="mt-2 list-inside list-disc space-y-1 text-sm text-amber-200/90">
                                @foreach ($report['warnings'] as $warning)
                                    <li>{{ $warning }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    <flux:separator />

                    {{-- Grid & Entry Stats --}}
                    <div>
                        <flux:heading class="mb-3">{{ __('Grid & entry statistics') }}</flux:heading>
                        <dl class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                            <div class="rounded-lg border border-line dark:border-zinc-800 p-3">
                                <dt class="text-xs text-ink-faint">{{ __('Total Entries') }}</dt>
                                <dd class="mt-1 text-lg font-semibold text-ink">{{ $report['stats']['word_count'] }}</dd>
                                <dd class="text-xs text-ink-faint">{{ $report['stats']['across_count'] }}A / {{ $report['stats']['down_count'] }}D</dd>
                            </div>
                            <div class="rounded-lg border border-line dark:border-zinc-800 p-3">
                                <dt class="text-xs text-ink-faint">{{ __('White Squares') }}</dt>
                                <dd class="mt-1 text-lg font-semibold text-ink">{{ $report['fill']['filled_cells'] }} / {{ $report['fill']['total_playable'] }}</dd>
                                <dd class="text-xs text-ink-faint">{{ __('filled') }}</dd>
                            </div>
                            <div class="rounded-lg border border-line dark:border-zinc-800 p-3">
                                <dt class="text-xs text-ink-faint">{{ __('Block Density') }}</dt>
                                <dd class="mt-1 text-lg font-semibold text-ink">{{ $report['stats']['block_density'] }}%</dd>
                                <dd class="text-xs text-ink-faint">{{ $report['stats']['black_count'] }} {{ __('blocks') }}</dd>
                            </div>
                            <div class="rounded-lg border border-line dark:border-zinc-800 p-3">
                                <dt class="text-xs text-ink-faint">{{ __('Word Lengths') }}</dt>
                                <dd class="mt-1 text-lg font-semibold text-ink">{{ $report['stats']['avg_word_length'] }}</dd>
                                <dd class="text-xs text-ink-faint">{{ __('min :min · max :max', ['min' => $report['stats']['min_word_length'], 'max' => $report['stats']['max_word_length']]) }}</dd>
                            </div>
                        </dl>
                    </div>

                    {{-- Structural Checks --}}
                    <div>
                        <flux:heading class="mb-3">{{ __('Structural checks') }}</flux:heading>
                        <div class="grid gap-2 sm:grid-cols-2">
                            <div class="flex items-center justify-between rounded-lg border border-line dark:border-zinc-800 px-3 py-2 text-sm">
                                <span class="text-ink-muted">{{ __('180° rotational symmetry') }}</span>
                                <flux:badge :color="$report['stats']['is_rotationally_symmetric'] ? 'emerald' : 'amber'" size="sm">
                                    {{ $report['stats']['is_rotationally_symmetric'] ? __('Pass') : __('Asymmetric') }}
                                </flux:badge>
                            </div>
                            <div class="flex items-center justify-between rounded-lg border border-line dark:border-zinc-800 px-3 py-2 text-sm">
                                <span class="text-ink-muted">{{ __('Grid connectivity') }}</span>
                                <flux:badge :color="$report['stats']['is_connected'] ? 'emerald' : 'red'" size="sm">
                                    {{ $report['stats']['is_connected'] ? __('Connected') : __('Split') }}
                                </flux:badge>
                            </div>
                            <div class="flex items-center justify-between rounded-lg border border-line dark:border-zinc-800 px-3 py-2 text-sm">
                                <span class="text-ink-muted">{{ __('All squares checked') }}</span>
                                <flux:badge :color="$report['stats']['is_fully_checked'] ? 'emerald' : 'amber'" size="sm">
                                    {{ $report['stats']['is_fully_checked'] ? __('Pass') : __('Unchecked cells') }}
                                </flux:badge>
                            </div>
                            <div class="flex items-center justify-between rounded-lg border border-line dark:border-zinc-800 px-3 py-2 text-sm">
                                <span class="text-ink-muted">{{ __('Clues complete') }}</span>
                                <flux:badge :color="$report['clues']['is_complete'] ? 'emerald' : 'red'" size="sm">
                                    {{ $report['clues']['is_complete'] ? __('Complete') : __('Incomplete') }}
                                </flux:badge>
                            </div>
                        </div>
                    </div>

                    {{-- Export Compatibility --}}
                    <div>
                        <flux:heading class="mb-3">{{ __('Format compatibility') }}</flux:heading>
                        <div class="grid gap-3 sm:grid-cols-3">
                            @foreach (['ipuz' => '.ipuz', 'puz' => '.puz', 'jpz' => '.jpz'] as $fmt => $label)
                                @php($compat = $report['format_compatibility'][$fmt])
                                <div class="rounded-lg border border-line dark:border-zinc-800 p-3">
                                    <div class="flex items-center justify-between">
                                        <span class="font-semibold text-ink">{{ $label }}</span>
                                        <flux:badge :color="$compat['compatible'] ? 'emerald' : 'amber'" size="sm">
                                            {{ $compat['compatible'] ? __('Lossless') : __('Warnings') }}
                                        </flux:badge>
                                    </div>
                                    @if ($compat['warnings'] !== [])
                                        <ul class="mt-2 space-y-1 text-xs text-ink-faint">
                                            @foreach ($compat['warnings'] as $warn)
                                                <li>• {{ $warn }}</li>
                                            @endforeach
                                        </ul>
                                    @else
                                        <p class="mt-2 text-xs text-ink-faint">{{ __('All grid features supported.') }}</p>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            @endif
        </div>

        {{-- What gets checked --}}
        <h2 class="mt-10 text-xl font-bold tracking-tight">{{ __('What this validator checks') }}</h2>
        <div class="mt-4 grid gap-4 sm:grid-cols-3">
            <div class="rounded-xl border border-line dark:border-zinc-800 bg-panel dark:bg-zinc-900/40 p-5">
                <p class="font-semibold text-ink">{{ __('Grid geometry') }}</p>
                <p class="mt-1 text-sm text-ink-faint">{{ __('Verifies 180-degree rotational symmetry, single-region connectivity, block density, and full two-way checking.') }}</p>
            </div>
            <div class="rounded-xl border border-line dark:border-zinc-800 bg-panel dark:bg-zinc-900/40 p-5">
                <p class="font-semibold text-ink">{{ __('Clues & fill') }}</p>
                <p class="mt-1 text-sm text-ink-faint">{{ __('Detects unfilled solution cells, missing Across or Down clue text, orphan clue numbers, and short entries.') }}</p>
            </div>
            <div class="rounded-xl border border-line dark:border-zinc-800 bg-panel dark:bg-zinc-900/40 p-5">
                <p class="font-semibold text-ink">{{ __('Cross-format parity') }}</p>
                <p class="mt-1 text-sm text-ink-faint">{{ __('Flags bars, void cells, and non-Latin-1 text that .puz or .jpz cannot represent without loss.') }}</p>
            </div>
        </div>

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
                <a href="{{ route('tools.maker') }}" wire:navigate class="text-amber-ink hover:underline">{{ __('Crossword Maker') }}</a>
            </div>
        </div>
    </div>
</div>