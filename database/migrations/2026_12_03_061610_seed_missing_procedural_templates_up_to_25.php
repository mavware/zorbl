<?php

use App\Models\Template;
use App\Services\TemplateTagger;
use App\Support\TemplateTargets;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public const int MAX_SIZE = 25;

    public const int TEMPLATES_PER_SIZE = 5;

    /**
     * Tests expect an empty templates table after migrations, so skip during
     * unit/feature test runs (dedicated migration tests call seedMissing() directly).
     */
    public function up(): void
    {
        if (app()->runningUnitTests()) {
            return;
        }

        $this->seedMissing();
    }

    public function down(?string $dataPath = null): void
    {
        $entries = $this->loadEntries($dataPath);

        if ($entries === []) {
            return;
        }

        $seededBySize = [];

        foreach ($entries as $entry) {
            $key = "{$entry['width']}x{$entry['height']}";
            $seededBySize[$key][self::fingerprint($entry['grid'])] = $entry['annotation']['philosophy'] ?? null;
        }

        DB::transaction(function () use ($seededBySize): void {
            foreach ($seededBySize as $size => $seeded) {
                [$width, $height] = array_map('intval', explode('x', $size));

                Template::withTrashed()
                    ->with('annotation')
                    ->where('width', $width)
                    ->where('height', $height)
                    ->where('is_active', true)
                    ->whereNull('styles')
                    ->get()
                    ->each(function (Template $template) use ($seeded): void {
                        $fp = self::fingerprint($template->grid);

                        if (! array_key_exists($fp, $seeded)) {
                            return;
                        }

                        $expectedPhilosophy = $seeded[$fp];

                        if ($expectedPhilosophy === null || $template->annotation?->philosophy === $expectedPhilosophy) {
                            $template->forceDelete();
                        }
                    });
            }
        });
    }

    /**
     * Seed up to TEMPLATES_PER_SIZE active templates for every width×height
     * combination in MIN_SIZE..MAX_SIZE that has no active template yet.
     */
    public function seedMissing(?string $dataPath = null): int
    {
        $entries = $this->loadEntries($dataPath);

        if ($entries === []) {
            return 0;
        }

        $covered = Template::query()
            ->where('is_active', true)
            ->whereBetween('width', [TemplateTargets::MIN_SIZE, self::MAX_SIZE])
            ->whereBetween('height', [TemplateTargets::MIN_SIZE, self::MAX_SIZE])
            ->select(['width', 'height'])
            ->distinct()
            ->get()
            ->mapWithKeys(fn (Template $template): array => ["{$template->width}x{$template->height}" => true])
            ->all();

        $bySize = [];
        foreach ($entries as $entry) {
            $bySize["{$entry['width']}x{$entry['height']}"][] = $entry;
        }

        $existingNames = [];
        $existingGrids = [];
        Template::withTrashed()
            ->get(['name', 'width', 'height', 'grid', 'styles'])
            ->each(function (Template $template) use (&$existingNames, &$existingGrids): void {
                $existingNames[$template->name] = true;
                if ($template->styles === null && is_array($template->grid)) {
                    $existingGrids["{$template->width}x{$template->height}:".self::fingerprint($template->grid)] = true;
                }
            });

        $tagger = app(TemplateTagger::class);
        $created = 0;

        DB::transaction(function () use ($covered, $bySize, &$existingNames, &$existingGrids, $tagger, &$created): void {
            for ($width = TemplateTargets::MIN_SIZE; $width <= self::MAX_SIZE; $width++) {
                for ($height = TemplateTargets::MIN_SIZE; $height <= self::MAX_SIZE; $height++) {
                    $key = "{$width}x{$height}";

                    if (isset($covered[$key]) || empty($bySize[$key])) {
                        continue;
                    }

                    $addedForSize = 0;

                    foreach ($bySize[$key] as $entry) {
                        if ($addedForSize >= self::TEMPLATES_PER_SIZE) {
                            break;
                        }

                        $gridKey = "{$key}:".self::fingerprint($entry['grid']);
                        if (isset($existingGrids[$gridKey])) {
                            continue;
                        }

                        $name = $this->uniqueName($entry['name'], $existingNames);
                        $existingNames[$name] = true;
                        $existingGrids[$gridKey] = true;

                        $template = Template::create([
                            'name' => $name,
                            'width' => $width,
                            'height' => $height,
                            'grid' => $entry['grid'],
                            'styles' => null,
                            'min_word_length' => (int) ($entry['min_word_length'] ?? 3),
                            'sort_order' => 0,
                            'is_active' => true,
                        ]);

                        if (is_array($entry['annotation'] ?? null)) {
                            $template->annotation()->create([
                                'philosophy' => $entry['annotation']['philosophy'],
                                'strengths' => $entry['annotation']['strengths'] ?? null,
                                'compromises' => $entry['annotation']['compromises'] ?? null,
                                'best_for' => $entry['annotation']['best_for'] ?? null,
                                'avoid_when' => $entry['annotation']['avoid_when'] ?? null,
                            ]);
                        }

                        $tagger->tag($template);

                        $addedForSize++;
                        $created++;
                    }
                }
            }
        });

        return $created;
    }

    /**
     * @return list<array{
     *     name: string,
     *     width: int,
     *     height: int,
     *     grid: array<int, array<int, int|string>>,
     *     min_word_length?: int,
     *     annotation?: array{
     *         philosophy: string,
     *         strengths?: list<string>|null,
     *         compromises?: list<string>|null,
     *         best_for?: string|null,
     *         avoid_when?: string|null,
     *     },
     * }>
     */
    private function loadEntries(?string $dataPath = null): array
    {
        $path = $dataPath ?? database_path('data/procedural-templates-25.json');

        if (! is_file($path)) {
            return [];
        }

        $decoded = json_decode((string) file_get_contents($path), true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * @param  array<string, true>  $existingNames
     */
    private function uniqueName(string $proposed, array $existingNames): string
    {
        $base = trim($proposed) !== '' ? trim($proposed) : 'Generated';
        $candidate = $base;
        $i = 2;

        while (isset($existingNames[$candidate])) {
            $candidate = "{$base} {$i}";
            $i++;
        }

        return $candidate;
    }

    /**
     * @param  array<int, array<int, int|string|null>>  $grid
     */
    private static function fingerprint(array $grid): string
    {
        return implode('/', array_map(
            fn (array $row): string => implode('', array_map(fn (mixed $cell): string => $cell === '#' ? '#' : '.', $row)),
            $grid,
        ));
    }
};
