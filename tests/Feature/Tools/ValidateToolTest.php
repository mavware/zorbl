<?php

use App\Services\CrosswordFileInspector;
use CrosswordBuilder\CrosswordIO\Crossword;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;

function validValidatorIpuzContent(): string
{
    return json_encode([
        'version' => 'http://ipuz.org/v2',
        'kind' => ['http://ipuz.org/crossword#1'],
        'dimensions' => ['width' => 3, 'height' => 3],
        'title' => 'Clean Grid',
        'author' => 'Ada Lovelace',
        'puzzle' => [
            [1, 2, 3],
            [4, 0, 0],
            [5, 0, 0],
        ],
        'solution' => [
            ['C', 'A', 'T'],
            ['A', 'R', 'E'],
            ['B', 'E', 'D'],
        ],
        'clues' => [
            'Across' => [[1, 'Feline'], [4, 'Exist'], [5, 'Sleep spot']],
            'Down' => [[1, 'Taxi'], [2, 'Is'], [3, 'Shirt']],
        ],
    ]);
}

function incompleteAsymmetricIpuzContent(): string
{
    return json_encode([
        'version' => 'http://ipuz.org/v2',
        'kind' => ['http://ipuz.org/crossword#1'],
        'dimensions' => ['width' => 3, 'height' => 3],
        'title' => 'Broken Grid',
        'puzzle' => [
            [1, 2, '#'],
            [3, 0, 4],
            [0, 5, 0],
        ],
        'solution' => [
            ['C', 'A', '#'],
            ['B', '', 'T'],
            ['X', 'L', 'O'],
        ],
        'clues' => [
            'Across' => [[1, 'California'], [3, ''], [99, 'Orphan']],
            'Down' => [[1, 'Cowboy'], [2, 'All'], [4, 'Also']],
        ],
    ]);
}

test('validator page is publicly accessible without authentication', function () {
    $this->get(route('tools.validate'))
        ->assertOk()
        ->assertSee('Crossword File Validator & Inspector');
});

test('validator page carries SEO content, matching FAQs, and structured data', function () {
    $html = $this->get(route('tools.validate'))->getContent();

    expect($html)
        ->toContain('<link rel="canonical" href="'.route('tools.validate').'"')
        ->toContain('<meta name="description"')
        ->toContain('"@type":"SoftwareApplication"')
        ->toContain('"@type":"FAQPage"')
        ->toContain('"@type":"BreadcrumbList"')
        ->toContain('What this validator checks')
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

test('validating a complete symmetric 3x3 ipuz reports valid status', function () {
    $file = UploadedFile::fake()->createWithContent('clean.ipuz', validValidatorIpuzContent());

    Livewire::test('pages::tools.validate')
        ->set('file', $file)
        ->assertSet('fileLoaded', true)
        ->assertSet('error', '')
        ->assertSet('report.status', 'valid')
        ->assertSet('report.fill.is_complete', true)
        ->assertSet('report.clues.is_complete', true)
        ->assertSet('report.stats.is_rotationally_symmetric', true)
        ->assertSet('report.stats.is_connected', true)
        ->assertSet('report.stats.is_fully_checked', true)
        ->assertSet('report.format_compatibility.puz.compatible', true)
        ->assertSee('Valid & Complete');
});

test('validating an incomplete asymmetric ipuz flags missing fill, missing clues, and asymmetry', function () {
    $file = UploadedFile::fake()->createWithContent('broken.ipuz', incompleteAsymmetricIpuzContent());

    Livewire::test('pages::tools.validate')
        ->set('file', $file)
        ->assertSet('fileLoaded', true)
        ->assertSet('report.status', 'issues')
        ->assertSet('report.fill.missing_cells', 1)
        ->assertSet('report.clues.is_complete', false)
        ->assertSet('report.clues.missing_across', [3, 5])
        ->assertSet('report.stats.is_rotationally_symmetric', false)
        ->assertSee('Issues Found')
        ->assertSee('Asymmetric');
});

test('crossword file inspector flags orphan clues and short entries', function () {
    $crossword = new Crossword(
        width: 3,
        height: 3,
        grid: [
            [1, 2, '#'],
            [3, 0, 4],
            ['#', 5, 0],
        ],
        solution: [
            ['C', 'A', '#'],
            ['B', 'O', 'T'],
            ['#', 'L', 'O'],
        ],
        clues_across: [
            ['number' => 1, 'clue' => 'California'],
            ['number' => 3, 'clue' => 'Robot'],
            ['number' => 5, 'clue' => 'Hello'],
            ['number' => 99, 'clue' => 'Orphan'],
        ],
        clues_down: [
            ['number' => 1, 'clue' => 'Cowboy'],
            ['number' => 2, 'clue' => 'All'],
            ['number' => 4, 'clue' => 'Also'],
        ],
    );

    $report = app(CrosswordFileInspector::class)->inspect($crossword);

    expect($report['status'])->toBe('issues')
        ->and($report['clues']['orphan_across'])->toBe([99])
        ->and($report['short_words'])->not->toBeEmpty();
});

test('validating an ipuz with void cells flags puz incompatibility', function () {
    $ipuz = json_encode([
        'version' => 'http://ipuz.org/v2',
        'kind' => ['http://ipuz.org/crossword#1'],
        'dimensions' => ['width' => 3, 'height' => 3],
        'title' => 'Void Grid',
        'puzzle' => [
            [null, 1, null],
            [2, 0, 3],
            [null, 4, null],
        ],
        'solution' => [
            [null, 'A', null],
            ['B', 'C', 'D'],
            [null, 'E', null],
        ],
        'clues' => [
            'Across' => [[2, 'Letter run']],
            'Down' => [[1, 'Ace']],
        ],
    ]);

    $file = UploadedFile::fake()->createWithContent('void.ipuz', $ipuz);

    Livewire::test('pages::tools.validate')
        ->set('file', $file)
        ->assertSet('fileLoaded', true)
        ->assertSet('report.stats.has_void_cells', true)
        ->assertSet('report.format_compatibility.puz.compatible', false)
        ->assertSet('report.format_compatibility.jpz.compatible', true);
});

test('uploading an invalid file to validator shows error', function () {
    $file = UploadedFile::fake()->createWithContent('bad.ipuz', 'not json');

    Livewire::test('pages::tools.validate')
        ->set('file', $file)
        ->assertSet('fileLoaded', false)
        ->assertSet('error', fn ($val) => $val !== '');
});

test('resetting the validator clears state', function () {
    $file = UploadedFile::fake()->createWithContent('clean.ipuz', validValidatorIpuzContent());

    Livewire::test('pages::tools.validate')
        ->set('file', $file)
        ->assertSet('fileLoaded', true)
        ->call('resetValidator')
        ->assertSet('fileLoaded', false)
        ->assertSet('report', null)
        ->assertSet('error', '');
});
