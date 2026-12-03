<?php

namespace App\Filament\Resources\Words\RelationManagers;

use App\Enums\PuzzlePublication;
use App\Models\ClueEntry;
use App\Models\Word;
use App\Services\ClueQualityChecker;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;

class ClueEntriesRelationManager extends RelationManager
{
    protected static string $relationship = 'clueEntries';

    protected static ?string $title = 'Clues';

    protected static bool $isLazy = false;

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Textarea::make('clue')
                    ->required()
                    ->minLength(2)
                    ->maxLength(500)
                    ->rows(3)
                    ->dehydrateStateUsing(fn (string $state): string => trim($state))
                    ->columnSpanFull(),
                Select::make('status')
                    ->options([
                        ClueEntry::STATUS_PENDING => 'Pending',
                        ClueEntry::STATUS_APPROVED => 'Approved',
                    ])
                    ->default(ClueEntry::STATUS_APPROVED)
                    ->required()
                    ->native(false),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('clue')
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['user', 'crossword', 'reviewer']))
            ->columns([
                TextColumn::make('clue')
                    ->searchable()
                    ->wrap(),
                TextColumn::make('quality_issues')
                    ->label('Quality')
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query
                        ->orderByRaw("COALESCE(json_array_length(quality_issues), 0) {$direction}")
                        ->orderBy('created_at', 'desc'))
                    ->state(fn (ClueEntry $record): ?string => $record->quality_issues === null ? null : count($record->quality_issues).' '.str('issue')->plural(count($record->quality_issues)))
                    ->placeholder('OK')
                    ->badge()
                    ->color(fn (ClueEntry $record): string => collect($record->quality_issues)->contains('severity', ClueQualityChecker::SEVERITY_ERROR) ? 'danger' : 'warning')
                    ->tooltip(fn (ClueEntry $record): ?string => $record->quality_issues === null ? null : $record->qualityIssuesSummary()),
                TextColumn::make('user.name')
                    ->label('Author')
                    ->searchable()
                    ->toggleable(),
                TextColumn::make('crossword.title')
                    ->label('Source')
                    ->state(fn (ClueEntry $record): ?string => $record->crossword?->title ?? $record->sourceLabel())
                    ->placeholder('Standalone')
                    ->limit(30)
                    ->toggleable(),
                TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        ClueEntry::STATUS_PENDING => 'warning',
                        ClueEntry::STATUS_APPROVED => 'success',
                        default => 'gray',
                    }),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->since()
                    ->toggleable(),
                TextColumn::make('reviewer.name')
                    ->label('Reviewed by')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('reviewed_at')
                    ->dateTime()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options([
                        ClueEntry::STATUS_PENDING => 'Pending',
                        ClueEntry::STATUS_APPROVED => 'Approved',
                    ]),
                SelectFilter::make('source')
                    ->label('Publication')
                    ->options(collect(PuzzlePublication::cases())
                        ->mapWithKeys(fn (PuzzlePublication $publication): array => [$publication->value => $publication->label()])
                        ->all()),
                Filter::make('has_quality_issues')
                    ->label('Has quality issues')
                    ->toggle()
                    ->query(fn (Builder $query): Builder => $query->whereNotNull('quality_issues')),
            ])
            ->defaultSort('created_at', 'desc')
            ->headerActions([
                CreateAction::make()
                    ->label('Add clue')
                    ->modalHeading(function (): string {
                        /** @var Word $word */
                        $word = $this->getOwnerRecord();

                        return "Add clue for {$word->word}";
                    })
                    ->mutateDataUsing(function (array $data): array {
                        $data['user_id'] = Auth::id();

                        if (($data['status'] ?? null) === ClueEntry::STATUS_APPROVED) {
                            $data['reviewed_by'] = Auth::id();
                            $data['reviewed_at'] = now();
                        }

                        return $data;
                    }),
            ])
            ->recordActions([
                Action::make('approve')
                    ->icon(Heroicon::Check)
                    ->color('success')
                    ->visible(fn (ClueEntry $record): bool => $record->status === ClueEntry::STATUS_PENDING)
                    ->requiresConfirmation()
                    ->action(function (ClueEntry $record): void {
                        $record->update([
                            'status' => ClueEntry::STATUS_APPROVED,
                            'reviewed_by' => Auth::id(),
                            'reviewed_at' => now(),
                        ]);

                        Notification::make()
                            ->title('Clue approved')
                            ->success()
                            ->send();
                    }),
                EditAction::make()
                    ->mutateDataUsing(function (array $data, ClueEntry $record): array {
                        if (($data['status'] ?? null) === ClueEntry::STATUS_APPROVED && $record->status !== ClueEntry::STATUS_APPROVED) {
                            $data['reviewed_by'] = Auth::id();
                            $data['reviewed_at'] = now();
                        }

                        return $data;
                    }),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('approve')
                        ->label('Approve selected')
                        ->icon(Heroicon::Check)
                        ->color('success')
                        ->requiresConfirmation()
                        ->action(function (Collection $records): void {
                            $records->each->update([
                                'status' => ClueEntry::STATUS_APPROVED,
                                'reviewed_by' => Auth::id(),
                                'reviewed_at' => now(),
                            ]);

                            Notification::make()
                                ->title('Clues approved')
                                ->success()
                                ->send();
                        }),
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
