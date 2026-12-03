<?php

namespace App\Models;

use App\Enums\PuzzlePublication;
use App\Observers\ClueEntryObserver;
use App\Services\ClueQualityChecker;
use Carbon\CarbonImmutable;
use Database\Factories\ClueEntryFactory;
use Eloquent;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $answer
 * @property string $clue
 * @property list<array{code: string, severity: string, message: string}>|null $quality_issues
 * @property int|null $crossword_id
 * @property int $user_id
 * @property string|null $direction
 * @property int|null $clue_number
 * @property string|null $source
 * @property CarbonImmutable|null $source_date
 * @property string $status
 * @property int|null $reviewed_by
 * @property CarbonImmutable|null $reviewed_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Crossword|null $crossword
 * @property-read Collection<int, ClueReport> $reports
 * @property-read int|null $reports_count
 * @property-read User $user
 * @property-read User|null $reviewer
 * @property-read Word|null $word
 *
 * @method static ClueEntryFactory factory($count = null, $state = [])
 * @method static Builder pending()
 * @method static Builder approved()
 *
 * @mixin Eloquent
 */
#[ObservedBy([ClueEntryObserver::class])]
class ClueEntry extends Model
{
    /** @use HasFactory<ClueEntryFactory> */
    use HasFactory;

    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    /** @var list<string> */
    protected $fillable = [
        'answer',
        'clue',
        'crossword_id',
        'user_id',
        'direction',
        'clue_number',
        'source',
        'source_date',
        'status',
        'reviewed_by',
        'reviewed_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'reviewed_at' => 'datetime',
            'source_date' => 'date',
            'quality_issues' => 'array',
        ];
    }

    /**
     * Where a scraped clue came from, e.g. "Newsday, 12 Oct 2026"; null for
     * clues that weren't scraped from a publication.
     */
    public function sourceLabel(): ?string
    {
        $publication = PuzzlePublication::tryFrom((string) $this->source);

        if ($publication === null) {
            return null;
        }

        return $this->source_date === null
            ? $publication->label()
            : $publication->label().', '.$this->source_date->format('j M Y');
    }

    public function crossword(): BelongsTo
    {
        return $this->belongsTo(Crossword::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /**
     * @return BelongsTo<Word, $this>
     */
    public function word(): BelongsTo
    {
        return $this->belongsTo(Word::class, 'answer', 'word');
    }

    /**
     * @return HasMany<ClueReport, $this>
     */
    public function reports(): HasMany
    {
        return $this->hasMany(ClueReport::class);
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PENDING);
    }

    public function scopeApproved(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_APPROVED);
    }

    /**
     * Re-run the clue quality checks, storing null when the clue is clean so
     * flagged entries can be found with a simple NULL check.
     */
    public function refreshQualityIssues(): void
    {
        $issues = app(ClueQualityChecker::class)->check($this->clue, $this->answer);

        $this->quality_issues = $issues === [] ? null : $issues;
    }

    /**
     * Quality issues JSON-encoded for bulk inserts and upserts, which skip
     * model casts and the observer.
     */
    public static function encodedQualityIssues(string $clue, string $answer): ?string
    {
        $issues = app(ClueQualityChecker::class)->check($clue, $answer);

        return $issues === [] ? null : json_encode($issues);
    }

    public function qualityIssuesSummary(): string
    {
        return collect($this->quality_issues ?? [])->pluck('message')->implode(', ');
    }
}
