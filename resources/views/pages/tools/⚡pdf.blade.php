<?php

use App\Enums\PdfLayout;
use App\Enums\PuzzleType;
use App\Models\Crossword as CrosswordModel;
use App\Services\PdfExporter;
use CrosswordBuilder\CrosswordIO\Crossword;
use CrosswordBuilder\CrosswordIO\Exceptions\IpuzImportException;
use CrosswordBuilder\CrosswordIO\Exceptions\JpzImportException;
use CrosswordBuilder\CrosswordIO\Exceptions\PdfImportException;
use CrosswordBuilder\CrosswordIO\Exceptions\PuzImportException;
use CrosswordBuilder\CrosswordIO\ImportDetector;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;
use Symfony\Component\HttpFoundation\StreamedResponse;

new
#[Title('Free Crossword to PDF Printer')]
#[Layout('layouts.public')]
class extends Component {
    use WithFileUploads;

    public $file;

    public string $orientation = 'portrait';

    public string $layout = PdfLayout::Standard->value;

    public bool $includeAnswerKey = true;

    public string $error = '';

    public bool $fileLoaded = false;

    public string $detectedFormat = '';

    public string $puzzleTitle = '';

    public int $puzzleWidth = 0;

    public int $puzzleHeight = 0;

    public int $clueCount = 0;

    public function updatedFile(): void
    {
        $this->validate([
            'file' => ['required', 'file', 'max:5120'],
        ]);

        $this->error = '';
        $this->fileLoaded = false;

        try {
            $crossword = $this->parseUploadedFile();
            $this->puzzleTitle = filled($crossword->title) ? (string) $crossword->title : __('Untitled');
            $this->puzzleWidth = $crossword->width;
            $this->puzzleHeight = $crossword->height;
            $this->clueCount = count($crossword->clues_across) + count($crossword->clues_down);
            $this->fileLoaded = true;

            $ext = strtolower($this->file->getClientOriginalExtension());
            $this->detectedFormat = match ($ext) {
                'puz' => 'Across Lite (.puz)',
                'jpz' => 'Crossword Compiler (.jpz)',
                'ipuz', 'json' => 'iPuz (.ipuz)',
                default => __('Unknown'),
            };
        } catch (IpuzImportException|PuzImportException|JpzImportException|PdfImportException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function downloadPdf(): ?StreamedResponse
    {
        if (! $this->file) {
            $this->error = __('Please upload a puzzle file first.');

            return null;
        }

        Validator::make(
            ['orientation' => $this->orientation, 'layout' => $this->layout],
            [
                'orientation' => ['required', Rule::in(['portrait', 'landscape'])],
                'layout' => ['required', Rule::enum(PdfLayout::class)],
            ],
        )->validate();

        $this->error = '';

        try {
            $dto = $this->parseUploadedFile();
        } catch (IpuzImportException|PuzImportException|JpzImportException|PdfImportException $e) {
            $this->error = $e->getMessage();

            return null;
        }

        $crossword = new CrosswordModel([
            'title' => $dto->title,
            'author' => $dto->author,
            'copyright' => $dto->copyright,
            'notes' => $dto->notes,
            'width' => $dto->width,
            'height' => $dto->height,
            'grid' => $dto->grid,
            'solution' => $dto->solution,
            'prefilled' => $dto->prefilled,
            'clues_across' => $dto->clues_across,
            'clues_down' => $dto->clues_down,
            'styles' => $dto->styles,
            'puzzle_type' => $dto->hasVoidCells() ? PuzzleType::Freestyle : PuzzleType::Standard,
        ]);

        $pdfBinary = app(PdfExporter::class)->export(
            crossword: $crossword,
            includeSolution: $this->includeAnswerKey,
            orientation: $this->orientation,
            layout: PdfLayout::from($this->layout),
        );

        $filename = str($dto->title ?: 'crossword')->slug()->append('.pdf')->toString();

        return response()->streamDownload(function () use ($pdfBinary): void {
            echo $pdfBinary;
        }, $filename, ['Content-Type' => 'application/pdf']);
    }

    public function resetPrinter(): void
    {
        $this->reset(['file', 'orientation', 'layout', 'includeAnswerKey', 'error', 'fileLoaded', 'detectedFormat', 'puzzleTitle', 'puzzleWidth', 'puzzleHeight', 'clueCount']);
        $this->orientation = 'portrait';
        $this->layout = PdfLayout::Standard->value;
        $this->includeAnswerKey = true;
    }

    private function parseUploadedFile(): Crossword
    {
        $contents = file_get_contents($this->file->getRealPath());
        $extension = $this->file->getClientOriginalExtension();
        $data = app(ImportDetector::class)->import($contents, $extension);

        return Crossword::fromArray($data);
    }
}
?>

<div>
    @php
        $pdfDescription = __('Free online crossword to PDF printer. Turn .puz (Across Lite), .jpz (Crossword Compiler), and .ipuz files into crisp, printable crossword PDFs with an optional answer key — no account required.');

        $faqs = [
            [
                'q' => __('Is the crossword PDF printer free?'),
                'a' => __('Yes. Turning a .puz, .jpz, or .ipuz file into a printable PDF is completely free, with no account or software download required.'),
            ],
            [
                'q' => __('Which crossword file formats can I print to PDF?'),
                'a' => __('You can upload Across Lite (.puz), Crossword Compiler (.jpz), and open-standard iPuz (.ipuz or .json) puzzle files.'),
            ],
            [
                'q' => __('Can I include an answer key in the PDF?'),
                'a' => __('Yes. Leave "Include answer key page" checked to append a filled solution grid on its own page, or uncheck it to print only the blank puzzle and clues.'),
            ],
            [
                'q' => __('Can I customize the page layout and orientation?'),
                'a' => __('Yes. Choose between portrait and landscape orientation and pick either a classic grid-above-clues layout or newspaper-style wrapped clue columns.'),
            ],
            [
                'q' => __('Are special grid features like circles and bars preserved?'),
                'a' => __('Yes. Shaded cells, circled letters, prefilled squares, and barred borders from .ipuz and .jpz files are rendered cleanly in the printable PDF.'),
            ],
            [
                'q' => __('What if I have a crossword PDF and want a .puz or .ipuz file?'),
                'a' => __('Use the free crossword file converter to import a puzzle from PDF and export it to .puz, .jpz, or .ipuz.'),
            ],
        ];
    @endphp

    <x-seo-meta
        title="Free Crossword to PDF Printer"
        :canonical="route('tools.pdf')"
        :description="$pdfDescription"
    />

    @push('head_meta')
        @php
            $toolJsonLd = [
                '@context' => 'https://schema.org',
                '@type' => 'SoftwareApplication',
                'name' => __('Crossword to PDF Printer'),
                'url' => route('tools.pdf'),
                'applicationCategory' => 'UtilitiesApplication',
                'operatingSystem' => 'Web browser',
                'description' => $pdfDescription,
                'isAccessibleForFree' => true,
                'offers' => ['@type' => 'Offer', 'price' => '0', 'priceCurrency' => 'USD'],
                'featureList' => ['.puz to PDF', '.jpz to PDF', '.ipuz to PDF', 'Optional answer key', 'Portrait and landscape layouts'],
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
                    ['@type' => 'ListItem', 'position' => 2, 'name' => __('Crossword to PDF Printer'), 'item' => route('tools.pdf')],
                ],
            ];
        @endphp
        <script type="application/ld+json">{!! json_encode($toolJsonLd, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>
        <script type="application/ld+json">{!! json_encode($faqJsonLd, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>
        <script type="application/ld+json">{!! json_encode($breadcrumbJsonLd, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>
    @endpush

    <div class="mx-auto max-w-2xl py-8">
        <header class="text-center">
            <h1 class="text-3xl font-bold tracking-tight sm:text-4xl">{{ __('Crossword to PDF Printer') }}</h1>
            <p class="mt-3 text-ink-faint">{{ __('Turn .puz, .jpz, and .ipuz puzzle files into crisp, print-ready PDFs with an optional answer key — free and instant in your browser.') }}</p>
        </header>

        <div class="mt-10 rounded-xl border border-line dark:border-zinc-800 bg-panel dark:bg-zinc-900/40 p-6 sm:p-8">
            @if (! $fileLoaded)
                <div class="space-y-4">
                    <flux:heading size="lg">{{ __('Upload a puzzle file') }}</flux:heading>
                    <flux:text class="text-ink-muted">
                        {{ __('Supported formats: .puz (Across Lite), .jpz (Crossword Compiler), .ipuz / .json (iPuz)') }}
                    </flux:text>

                    <div>
                        <flux:input type="file" wire:model="file" accept=".ipuz,.json,.puz,.jpz" />
                        <flux:error name="file" />
                    </div>

                    <div wire:loading wire:target="file" class="flex items-center gap-2 text-sm text-ink-muted">
                        <flux:icon.arrow-path class="h-4 w-4 animate-spin" />
                        {{ __('Reading file…') }}
                    </div>

                    @if ($error)
                        <div class="rounded-lg border border-red-800 bg-red-950/50 p-4">
                            <flux:text class="text-red-400">{{ $error }}</flux:text>
                        </div>
                    @endif
                </div>
            @else
                <div class="space-y-6">
                    <div class="flex items-start justify-between gap-4">
                        <div>
                            <flux:heading size="lg">{{ $puzzleTitle }}</flux:heading>
                            <flux:text class="mt-1 text-ink-muted">
                                {{ $detectedFormat }} · {{ $puzzleWidth }}×{{ $puzzleHeight }} · {{ trans_choice(':count clue|:count clues', $clueCount) }}
                            </flux:text>
                        </div>
                        <flux:button variant="ghost" size="sm" icon="x-mark" wire:click="resetPrinter">
                            {{ __('Clear') }}
                        </flux:button>
                    </div>

                    <flux:separator />

                    <div class="space-y-3">
                        <flux:heading>{{ __('Page orientation') }}</flux:heading>
                        <flux:radio.group wire:model="orientation" variant="cards" class="flex-col sm:flex-row">
                            <flux:radio value="portrait" label="{{ __('Portrait') }}" description="{{ __('Letter (8.5 × 11 in)') }}" />
                            <flux:radio value="landscape" label="{{ __('Landscape') }}" description="{{ __('Letter (11 × 8.5 in)') }}" />
                        </flux:radio.group>
                    </div>

                    <div class="space-y-3">
                        <flux:heading>{{ __('Layout style') }}</flux:heading>
                        <flux:select wire:model="layout">
                            @foreach (PdfLayout::cases() as $layoutOption)
                                <flux:select.option value="{{ $layoutOption->value }}">
                                    {{ __($layoutOption->label()) }} — {{ __($layoutOption->description()) }}
                                </flux:select.option>
                            @endforeach
                        </flux:select>
                    </div>

                    <div>
                        <flux:checkbox wire:model="includeAnswerKey" label="{{ __('Include answer key page') }}" description="{{ __('Adds the filled solution grid on a separate page at the end of the PDF.') }}" />
                    </div>

                    @if ($error)
                        <div class="rounded-lg border border-red-800 bg-red-950/50 p-4">
                            <flux:text class="text-red-400">{{ $error }}</flux:text>
                        </div>
                    @endif

                    <flux:button variant="primary" wire:click="downloadPdf" wire:loading.attr="disabled" class="w-full">
                        <span wire:loading.remove wire:target="downloadPdf">{{ __('Generate & Download PDF') }}</span>
                        <span wire:loading wire:target="downloadPdf">{{ __('Generating PDF…') }}</span>
                    </flux:button>
                </div>
            @endif
        </div>

        {{-- Popular print workflows --}}
        <h2 class="mt-10 text-xl font-bold tracking-tight">{{ __('Supported print conversions') }}</h2>
        <div class="mt-4 grid gap-4 sm:grid-cols-3">
            <div class="rounded-xl border border-line dark:border-zinc-800 bg-panel dark:bg-zinc-900/40 p-5">
                <p class="font-semibold text-ink">.puz to PDF</p>
                <p class="mt-1 text-sm text-ink-faint">{{ __('Print classic Across Lite puzzle files on clean US Letter sheets for pen-and-paper solving.') }}</p>
            </div>
            <div class="rounded-xl border border-line dark:border-zinc-800 bg-panel dark:bg-zinc-900/40 p-5">
                <p class="font-semibold text-ink">.jpz to PDF</p>
                <p class="mt-1 text-sm text-ink-faint">{{ __('Render Crossword Compiler puzzles with circles, shaded cells, and crisp clue columns.') }}</p>
            </div>
            <div class="rounded-xl border border-line dark:border-zinc-800 bg-panel dark:bg-zinc-900/40 p-5">
                <p class="font-semibold text-ink">.ipuz to PDF</p>
                <p class="mt-1 text-sm text-ink-faint">{{ __('Turn modern open-standard .ipuz files — including barred and shaped grids — into printouts.') }}</p>
            </div>
        </div>

        {{-- How it works --}}
        <h2 class="mt-10 text-xl font-bold tracking-tight">{{ __('How to print a crossword file to PDF') }}</h2>
        <ol class="mt-4 space-y-3">
            <li class="flex gap-3">
                <span class="flex size-6 shrink-0 items-center justify-center rounded-full bg-amber-500/15 text-sm font-bold text-amber-600 dark:text-amber-500">1</span>
                <span class="text-sm text-ink-muted">{{ __('Upload your .puz, .jpz, or .ipuz crossword file.') }}</span>
            </li>
            <li class="flex gap-3">
                <span class="flex size-6 shrink-0 items-center justify-center rounded-full bg-amber-500/15 text-sm font-bold text-amber-600 dark:text-amber-500">2</span>
                <span class="text-sm text-ink-muted">{{ __('Pick portrait or landscape orientation, a clue layout style, and whether to include the answer key.') }}</span>
            </li>
            <li class="flex gap-3">
                <span class="flex size-6 shrink-0 items-center justify-center rounded-full bg-amber-500/15 text-sm font-bold text-amber-600 dark:text-amber-500">3</span>
                <span class="text-sm text-ink-muted">{{ __('Click Generate & Download PDF to save a print-ready file to your device.') }}</span>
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
                <a href="{{ route('tools.validate') }}" wire:navigate class="text-amber-ink hover:underline">{{ __('File Validator') }}</a>
                <a href="{{ route('tools.maker') }}" wire:navigate class="text-amber-ink hover:underline">{{ __('Crossword Maker') }}</a>
            </div>
        </div>
    </div>
</div>