<?php

namespace App\Services;

use CrosswordBuilder\CrosswordIO\Crossword;
use CrosswordBuilder\CrosswordIO\Exceptions\ExportValidationException;
use CrosswordBuilder\CrosswordIO\Exporters\JpzExporter;
use CrosswordBuilder\CrosswordIO\Exporters\PuzExporter;
use CrosswordBuilder\CrosswordIO\GridNumberer;

class CrosswordFileInspector
{
    public function __construct(
        private readonly GridNumberer $numberer,
        private readonly TemplateStatsService $statsService,
        private readonly PuzExporter $puzExporter,
        private readonly JpzExporter $jpzExporter,
    ) {}

    /**
     * Inspect a parsed crossword file for structural stats, completeness, and format compatibility.
     *
     * @return array{
     *     title: string,
     *     author: ?string,
     *     copyright: ?string,
     *     notes: ?string,
     *     width: int,
     *     height: int,
     *     status: 'valid'|'warnings'|'issues',
     *     stats: array<string, mixed>,
     *     fill: array{total_playable: int, filled_cells: int, missing_cells: int, is_complete: bool},
     *     clues: array{
     *         across_slots: int,
     *         down_slots: int,
     *         across_filled: int,
     *         down_filled: int,
     *         missing_across: list<int>,
     *         missing_down: list<int>,
     *         orphan_across: list<int>,
     *         orphan_down: list<int>,
     *         is_complete: bool,
     *     },
     *     short_words: list<array{direction: string, number: int, length: int}>,
     *     format_compatibility: array{
     *         ipuz: array{compatible: bool, warnings: list<string>},
     *         puz: array{compatible: bool, warnings: list<string>},
     *         jpz: array{compatible: bool, warnings: list<string>},
     *     },
     *     issues: list<string>,
     *     warnings: list<string>,
     * }
     */
    public function inspect(Crossword $crossword): array
    {
        $styles = $crossword->styles ?? [];
        $numbered = $this->numberer->number($crossword->grid, $crossword->width, $crossword->height, $styles, 2);
        $templateStats = $this->statsService->forGrid($crossword->grid, $crossword->width, $crossword->height, $styles);

        $blackSquares = 0;
        $voidCells = 0;
        $totalPlayable = 0;
        $filledCells = 0;

        for ($r = 0; $r < $crossword->height; $r++) {
            for ($c = 0; $c < $crossword->width; $c++) {
                $gridCell = $crossword->grid[$r][$c] ?? null;
                $solCell = $crossword->solution[$r][$c] ?? null;

                if ($gridCell === null || $solCell === null) {
                    $voidCells++;

                    continue;
                }

                if ($gridCell === '#' || $solCell === '#') {
                    $blackSquares++;

                    continue;
                }

                $totalPlayable++;

                if (is_string($solCell) && trim($solCell) !== '') {
                    $filledCells++;
                }
            }
        }

        $missingCells = $totalPlayable - $filledCells;
        $isFillComplete = $totalPlayable > 0 && $missingCells === 0;

        $hasCircles = false;
        foreach ($styles as $style) {
            if (($style['shapebg'] ?? null) === 'circle') {
                $hasCircles = true;
                break;
            }
        }

        $acrossByNumber = $this->mapCluesByNumber($crossword->clues_across);
        $downByNumber = $this->mapCluesByNumber($crossword->clues_down);

        $acrossSlotNumbers = array_map(fn (array $slot): int => $slot['number'], $numbered['across']);
        $downSlotNumbers = array_map(fn (array $slot): int => $slot['number'], $numbered['down']);

        $missingAcross = [];
        $acrossFilled = 0;
        foreach ($acrossSlotNumbers as $num) {
            if (isset($acrossByNumber[$num]) && trim($acrossByNumber[$num]) !== '') {
                $acrossFilled++;
            } else {
                $missingAcross[] = $num;
            }
        }

        $missingDown = [];
        $downFilled = 0;
        foreach ($downSlotNumbers as $num) {
            if (isset($downByNumber[$num]) && trim($downByNumber[$num]) !== '') {
                $downFilled++;
            } else {
                $missingDown[] = $num;
            }
        }

        $orphanAcross = array_values(array_diff(array_keys($acrossByNumber), $acrossSlotNumbers));
        $orphanDown = array_values(array_diff(array_keys($downByNumber), $downSlotNumbers));

        $isCluesComplete = count($acrossSlotNumbers) > 0
            && count($downSlotNumbers) > 0
            && $missingAcross === []
            && $missingDown === [];

        $shortWords = [];
        foreach ($numbered['across'] as $slot) {
            if ($slot['length'] < 3) {
                $shortWords[] = ['direction' => 'Across', 'number' => $slot['number'], 'length' => $slot['length']];
            }
        }
        foreach ($numbered['down'] as $slot) {
            if ($slot['length'] < 3) {
                $shortWords[] = ['direction' => 'Down', 'number' => $slot['number'], 'length' => $slot['length']];
            }
        }

        $puzCompatibility = $this->checkExporterCompatibility(fn () => $this->puzExporter->validate($crossword));
        $jpzCompatibility = $this->checkExporterCompatibility(fn () => $this->jpzExporter->validate($crossword));

        $issues = [];
        $warnings = [];

        if ($totalPlayable === 0) {
            $issues[] = __('The grid has no playable white squares.');
        }

        if ($missingCells > 0) {
            $issues[] = trans_choice(
                ':count playable square is missing a solution letter.|:count playable squares are missing solution letters.',
                $missingCells,
                ['count' => $missingCells],
            );
        }

        if ($missingAcross !== []) {
            $issues[] = __('Missing Across clue text for: :numbers.', ['numbers' => implode(', ', $missingAcross)]);
        }

        if ($missingDown !== []) {
            $issues[] = __('Missing Down clue text for: :numbers.', ['numbers' => implode(', ', $missingDown)]);
        }

        if ($orphanAcross !== []) {
            $issues[] = __('Orphan Across clue numbers not found in grid: :numbers.', ['numbers' => implode(', ', $orphanAcross)]);
        }

        if ($orphanDown !== []) {
            $issues[] = __('Orphan Down clue numbers not found in grid: :numbers.', ['numbers' => implode(', ', $orphanDown)]);
        }

        if (! $templateStats->isConnected && $totalPlayable > 0) {
            $issues[] = __('The white squares are split into disconnected regions.');
        }

        if (! $templateStats->isRotationallySymmetric) {
            $warnings[] = __('Grid blocks do not have 180-degree rotational symmetry.');
        }

        if (! $templateStats->isFullyChecked && $totalPlayable > 0) {
            $warnings[] = __('Grid has unchecked white squares (squares that appear in only one direction).');
        }

        if ($shortWords !== []) {
            $warnings[] = trans_choice(
                ':count entry is shorter than 3 letters.|:count entries are shorter than 3 letters.',
                count($shortWords),
                ['count' => count($shortWords)],
            );
        }

        $status = 'valid';
        if ($issues !== []) {
            $status = 'issues';
        } elseif ($warnings !== []) {
            $status = 'warnings';
        }

        return [
            'title' => filled($crossword->title) ? (string) $crossword->title : __('Untitled'),
            'author' => filled($crossword->author) ? (string) $crossword->author : null,
            'copyright' => filled($crossword->copyright) ? (string) $crossword->copyright : null,
            'notes' => filled($crossword->notes) ? (string) $crossword->notes : null,
            'width' => $crossword->width,
            'height' => $crossword->height,
            'status' => $status,
            'stats' => [
                'cell_count' => $templateStats->cellCount,
                'white_count' => $totalPlayable,
                'black_count' => $blackSquares,
                'void_count' => $voidCells,
                'block_density' => round($templateStats->blockDensity * 100, 1),
                'across_count' => $templateStats->acrossWordCount,
                'down_count' => $templateStats->downWordCount,
                'word_count' => $templateStats->wordCount,
                'min_word_length' => $templateStats->minWordLength,
                'max_word_length' => $templateStats->maxWordLength,
                'avg_word_length' => round($templateStats->avgWordLength, 1),
                'is_rotationally_symmetric' => $templateStats->isRotationallySymmetric,
                'is_mirror_horizontal' => $templateStats->isMirrorHorizontal,
                'is_mirror_vertical' => $templateStats->isMirrorVertical,
                'is_fully_checked' => $templateStats->isFullyChecked,
                'is_connected' => $templateStats->isConnected,
                'has_bars' => $crossword->hasBars(),
                'has_void_cells' => $crossword->hasVoidCells(),
                'has_circles' => $hasCircles,
            ],
            'fill' => [
                'total_playable' => $totalPlayable,
                'filled_cells' => $filledCells,
                'missing_cells' => $missingCells,
                'is_complete' => $isFillComplete,
            ],
            'clues' => [
                'across_slots' => count($acrossSlotNumbers),
                'down_slots' => count($downSlotNumbers),
                'across_filled' => $acrossFilled,
                'down_filled' => $downFilled,
                'missing_across' => $missingAcross,
                'missing_down' => $missingDown,
                'orphan_across' => $orphanAcross,
                'orphan_down' => $orphanDown,
                'is_complete' => $isCluesComplete,
            ],
            'short_words' => $shortWords,
            'format_compatibility' => [
                'ipuz' => ['compatible' => true, 'warnings' => []],
                'puz' => $puzCompatibility,
                'jpz' => $jpzCompatibility,
            ],
            'issues' => $issues,
            'warnings' => $warnings,
        ];
    }

    /**
     * @param  array<int, array{number: int, clue: string}>  $clues
     * @return array<int, string>
     */
    private function mapCluesByNumber(array $clues): array
    {
        $map = [];
        foreach ($clues as $entry) {
            if (isset($entry['number'])) {
                $map[(int) $entry['number']] = (string) ($entry['clue'] ?? '');
            }
        }

        return $map;
    }

    /**
     * @return array{compatible: bool, warnings: list<string>}
     */
    private function checkExporterCompatibility(callable $validator): array
    {
        try {
            $validator();

            return ['compatible' => true, 'warnings' => []];
        } catch (ExportValidationException $e) {
            return [
                'compatible' => false,
                'warnings' => array_map(fn ($feature): string => $feature->label(), $e->unsupportedFeatures),
            ];
        }
    }
}
