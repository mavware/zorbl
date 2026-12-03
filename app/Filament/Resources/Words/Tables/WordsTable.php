<?php

namespace App\Filament\Resources\Words\Tables;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class WordsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('word')
                    ->searchable()
                    ->sortable()
                    ->fontFamily('mono'),
                TextColumn::make('length')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('score')
                    ->numeric(decimalPlaces: 1)
                    ->sortable(),
                TextColumn::make('clue_entries_count')
                    ->counts('clueEntries')
                    ->label('Clues')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Filter::make('has_clues')
                    ->label('Has clues')
                    ->toggle()
                    ->query(fn (Builder $query): Builder => $query->whereHas('clueEntries')),
            ])
            ->defaultSort('word', 'asc')
            ->paginationPageOptions([10, 25, 50, 100])
            ->defaultPaginationPageOption(50)
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
