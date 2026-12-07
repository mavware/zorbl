<?php

use Illuminate\Http\UploadedFile;
use Livewire\Livewire;

function pdfToolIpuzContent(): string
{
    return json_encode([
        'version' => 'http://ipuz.org/v2',
        'kind' => ['http://ipuz.org/crossword#1'],
        'dimensions' => ['width' => 3, 'height' => 3],
        'title' => 'Printable Mini',
        'author' => 'Test Author',
        'puzzle' => [
            [1, 2, '#'],
            [3, 0, 4],
            ['#', 5, 0],
        ],
        'solution' => [
            ['C', 'A', '#'],
            ['B', 'O', 'T'],
            ['#', 'L', 'O'],
        ],
        'clues' => [
            'Across' => [[1, 'California'], [3, 'Robot'], [5, 'Hello']],
            'Down' => [[1, 'Cowboy'], [2, 'All'], [4, 'Also']],
        ],
    ]);
}

test('pdf printer page is publicly accessible without authentication', function () {
    $this->get(route('tools.pdf'))
        ->assertOk()
        ->assertSee('Crossword to PDF Printer');
});

test('pdf printer page carries SEO content, matching FAQs, and structured data', function () {
    $html = $this->get(route('tools.pdf'))->getContent();

    expect($html)
        ->toContain('<link rel="canonical" href="'.route('tools.pdf').'"')
        ->toContain('<meta name="description"')
        ->toContain('"@type":"SoftwareApplication"')
        ->toContain('"@type":"FAQPage"')
        ->toContain('"@type":"BreadcrumbList"')
        ->toContain('How to print a crossword file to PDF')
        ->toContain('.puz to PDF')
        ->toContain('Frequently asked questions');

    preg_match_all('#<script type="application/ld\+json">(.+?)</script>#s', $html, $m);
    expect($m[1])->not->toBeEmpty();

    $faqBlock = null;
    foreach ($m[1] as $block) {
        $decoded = json_decode($block, true);
        expect(json_last_error())->toBe(JSON_ERROR_NONE);
        if (($decoded['@type'] ?? null) === 'FAQPage') {
            $faqBlock = $decoded;
        }
    }

    expect($faqBlock)->not->toBeNull();
    foreach ($faqBlock['mainEntity'] as $question) {
        expect($html)->toContain($question['name']);
    }
});

test('uploading a valid puzzle file loads metadata for PDF printing', function () {
    $file = UploadedFile::fake()->createWithContent('mini.ipuz', pdfToolIpuzContent());

    Livewire::test('pages::tools.pdf')
        ->set('file', $file)
        ->assertSet('fileLoaded', true)
        ->assertSet('puzzleTitle', 'Printable Mini')
        ->assertSet('puzzleWidth', 3)
        ->assertSet('puzzleHeight', 3)
        ->assertSet('clueCount', 6)
        ->assertSet('error', '');
});

test('uploading an invalid puzzle file shows an error', function () {
    $file = UploadedFile::fake()->createWithContent('bad.ipuz', 'not valid json');

    Livewire::test('pages::tools.pdf')
        ->set('file', $file)
        ->assertSet('fileLoaded', false)
        ->assertSet('error', fn ($val) => $val !== '');
});

test('generating a pdf from a valid ipuz streams a pdf download', function () {
    $file = UploadedFile::fake()->createWithContent('mini.ipuz', pdfToolIpuzContent());

    $component = Livewire::test('pages::tools.pdf')
        ->set('file', $file)
        ->assertSet('fileLoaded', true)
        ->set('orientation', 'landscape')
        ->set('includeAnswerKey', false)
        ->call('downloadPdf')
        ->assertFileDownloaded('printable-mini.pdf');

    $download = $component->effects['download'] ?? null;
    expect($download)->not->toBeNull()
        ->and(base64_decode($download['content']))->toStartWith('%PDF-');
});

test('downloading without a file shows an error', function () {
    Livewire::test('pages::tools.pdf')
        ->call('downloadPdf')
        ->assertSet('error', fn ($val) => str_contains($val, 'upload'));
});

test('resetting the pdf printer clears state', function () {
    $file = UploadedFile::fake()->createWithContent('mini.ipuz', pdfToolIpuzContent());

    Livewire::test('pages::tools.pdf')
        ->set('file', $file)
        ->assertSet('fileLoaded', true)
        ->call('resetPrinter')
        ->assertSet('fileLoaded', false)
        ->assertSet('puzzleTitle', '')
        ->assertSet('orientation', 'portrait')
        ->assertSet('includeAnswerKey', true)
        ->assertSet('error', '');
});
