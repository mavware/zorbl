<?php

use App\Enums\TemplateGeneratorStyle;
use App\Models\Template;
use App\Services\TemplateGridScorer;
use App\Services\TemplateStatsService;
use App\Support\TemplateTargets;
use Database\Factories\TemplateFactory;

function templateBackfillMigration(): object
{
    return require database_path('migrations/2026_12_03_055646_seed_missing_procedural_templates.php');
}

test('the migration skips automatically when running unit tests', function (): void {
    templateBackfillMigration()->up();

    expect(Template::count())->toBe(0);
});

test('the migration seeds five active templates for missing sizes only and rolls back cleanly', function (): void {
    // 5×5 already has an active template so it must be skipped.
    $existingActive = Template::factory()->square(5)->create(['is_active' => true, 'name' => 'Existing 5x5']);

    // 5×6 only has an inactive draft (and shares one grid with the bundle) and 5×7 only has a soft-deleted active template.
    $grid5x6A = [
        [0, 0, 0, '#', '#'],
        [0, 0, 0, 0, 0],
        [0, 0, 0, 0, 0],
        [0, 0, 0, 0, 0],
        [0, 0, 0, 0, 0],
        ['#', '#', 0, 0, 0],
    ];
    $grid5x6B = [
        ['#', 0, 0, 0, 0],
        [0, 0, 0, 0, 0],
        [0, 0, 0, 0, 0],
        [0, 0, 0, 0, 0],
        [0, 0, 0, 0, 0],
        [0, 0, 0, 0, '#'],
    ];
    $inactiveDraft = Template::factory()->create([
        'name' => 'Standard 5×6 #1',
        'width' => 5,
        'height' => 6,
        'grid' => $grid5x6A,
        'styles' => null,
        'is_active' => false,
    ]);
    $softDeleted = Template::factory()->create([
        'name' => 'Deleted 5x7',
        'width' => 5,
        'height' => 7,
        'grid' => TemplateFactory::openGrid(5, 7),
        'is_active' => true,
    ]);
    $softDeleted->delete();

    $entries = [
        [
            'name' => 'Standard 5×5 #1',
            'width' => 5,
            'height' => 5,
            'grid' => TemplateFactory::openGrid(5, 5),
            'min_word_length' => 3,
            'annotation' => ['philosophy' => 'Should be skipped because 5×5 is active.'],
        ],
        [
            'name' => 'Standard 5×6 #1',
            'width' => 5,
            'height' => 6,
            'grid' => $grid5x6A,
            'min_word_length' => 3,
            'annotation' => ['philosophy' => 'Duplicate grid of inactive draft should be skipped without colliding.'],
        ],
    ];

    for ($i = 1; $i <= 5; $i++) {
        $grid = $grid5x6B;
        $grid[1][$i - 1] = '#';
        $grid[4][5 - $i] = '#';

        $entries[] = [
            'name' => $i === 1 ? 'Standard 5×6 #1' : "Standard 5×6 #{$i}",
            'width' => 5,
            'height' => 6,
            'grid' => $grid,
            'min_word_length' => 3,
            'annotation' => [
                'philosophy' => "5×6 layout {$i}.",
                'strengths' => ['Balanced'],
                'compromises' => [],
                'best_for' => 'Mini',
                'avoid_when' => null,
            ],
        ];
    }

    for ($i = 1; $i <= 6; $i++) {
        $grid = TemplateFactory::openGrid(5, 7);
        if ($i === 6) {
            $grid[1][0] = '#';
            $grid[5][4] = '#';
        } else {
            $grid[0][$i - 1] = '#';
            $grid[6][5 - $i] = '#';
        }

        $entries[] = [
            'name' => "Standard 5×7 #{$i}",
            'width' => 5,
            'height' => 7,
            'grid' => $grid,
            'min_word_length' => 3,
            'annotation' => ['philosophy' => "5×7 layout {$i}."],
        ];
    }

    $tempPath = tempnam(sys_get_temp_dir(), 'tpl-mig-');
    file_put_contents($tempPath, json_encode($entries, JSON_THROW_ON_ERROR));

    try {
        $migration = templateBackfillMigration();
        $created = $migration->seedMissing($tempPath);

        expect($created)->toBe(10)
            ->and(Template::where('width', 5)->where('height', 5)->where('is_active', true)->count())->toBe(1)
            ->and(Template::where('width', 5)->where('height', 6)->where('is_active', true)->count())->toBe(5)
            ->and(Template::where('width', 5)->where('height', 7)->where('is_active', true)->count())->toBe(5)
            ->and(Template::where('name', 'Standard 5×6 #1 2')->exists())->toBeTrue();

        $seeded5x6 = Template::with(['annotation', 'templateTags'])
            ->where('width', 5)
            ->where('height', 6)
            ->where('is_active', true)
            ->first();

        expect($seeded5x6?->annotation)->not->toBeNull()
            ->and($seeded5x6?->templateTags)->not->toBeEmpty();

        // Idempotent when re-run.
        expect($migration->seedMissing($tempPath))->toBe(0);

        // Down removes seeded rows while preserving pre-existing templates.
        $migration->down($tempPath);

        expect(Template::find($existingActive->id))->not->toBeNull()
            ->and(Template::find($inactiveDraft->id))->not->toBeNull()
            ->and(Template::withTrashed()->find($softDeleted->id))->not->toBeNull()
            ->and(Template::where('width', 5)->where('height', 6)->where('is_active', true)->count())->toBe(0)
            ->and(Template::where('width', 5)->where('height', 7)->where('is_active', true)->count())->toBe(0);
    } finally {
        @unlink($tempPath);
    }
});

test('the bundled procedural templates cover every size from 5×5 to 21×21 with five valid unique templates', function (): void {
    $path = database_path('data/procedural-templates.json');
    expect(is_file($path))->toBeTrue();

    $entries = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
    $statsService = app(TemplateStatsService::class);
    $scorer = app(TemplateGridScorer::class);

    $grouped = [];
    foreach ($entries as $entry) {
        $grouped["{$entry['width']}x{$entry['height']}"][] = $entry;
    }
    unset($entries);

    $errors = [];

    for ($width = TemplateTargets::MIN_SIZE; $width <= 21; $width++) {
        for ($height = TemplateTargets::MIN_SIZE; $height <= 21; $height++) {
            $key = "{$width}x{$height}";
            $sizeEntries = $grouped[$key] ?? [];
            unset($grouped[$key]);

            if (count($sizeEntries) !== 5) {
                $errors[] = "Expected 5 templates for {$key}, got ".count($sizeEntries);

                continue;
            }

            $seen = [];
            $targets = TemplateTargets::for($width, $height, TemplateGeneratorStyle::Standard)
                ->with(['minTouchingBlocks' => 0]);

            foreach ($sizeEntries as $index => $entry) {
                $fingerprint = json_encode($entry['grid'], JSON_THROW_ON_ERROR);
                if (isset($seen[$fingerprint])) {
                    $errors[] = "Duplicate grid in {$key} (#{$index})";
                }
                $seen[$fingerprint] = true;

                $stats = $statsService->forGrid($entry['grid'], $width, $height);
                $score = $scorer->score($entry['grid'], $targets);

                if (! $stats->isRotationallySymmetric) {
                    $errors[] = "Not symmetric in {$key} (#{$index})";
                }
                if (! $stats->isConnected) {
                    $errors[] = "Not connected in {$key} (#{$index})";
                }
                if (! $stats->isFullyChecked) {
                    $errors[] = "Not fully checked in {$key} (#{$index})";
                }
                if ($stats->minWordLength < 3) {
                    $errors[] = "Short word ({$stats->minWordLength}) in {$key} (#{$index})";
                }
                if ($score->hardViolations !== []) {
                    $errors[] = "Hard violation in {$key} (#{$index}): ".implode(', ', $score->hardViolations);
                }
            }
        }
    }

    unset($grouped);
    gc_collect_cycles();

    expect($errors)->toBe([]);
});
