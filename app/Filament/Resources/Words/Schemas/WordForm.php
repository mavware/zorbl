<?php

namespace App\Filament\Resources\Words\Schemas;

use App\Models\Word;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class WordForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('word')
                    ->required()
                    ->minLength(2)
                    ->maxLength(50)
                    ->regex('/^\s*[A-Za-z]+\s*$/')
                    ->validationMessages(['regex' => 'Word must contain only letters.'])
                    ->mutateStateForValidationUsing(fn (?string $state): ?string => $state === null ? null : mb_strtoupper(trim($state)))
                    ->unique(ignoreRecord: true)
                    ->dehydrateStateUsing(fn (string $state): string => mb_strtoupper(trim($state)))
                    ->extraInputAttributes(['class' => 'font-mono uppercase']),
                TextInput::make('score')
                    ->numeric()
                    ->required()
                    ->default(Word::SCORE_ACCEPTABLE)
                    ->minValue(0)
                    ->maxValue(100)
                    ->step(0.5)
                    ->helperText('55+ lively fill, 40–45 acceptable, 30 and below poor, 20 unvetted.'),
            ])
            ->columns(2);
    }
}
