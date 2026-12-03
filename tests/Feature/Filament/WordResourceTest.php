<?php

use App\Filament\Resources\Words\Pages\CreateWord;
use App\Filament\Resources\Words\Pages\EditWord;
use App\Filament\Resources\Words\Pages\ListWords;
use App\Filament\Resources\Words\RelationManagers\ClueEntriesRelationManager;
use App\Filament\Resources\Words\WordResource;
use App\Models\ClueEntry;
use App\Models\User;
use App\Models\Word;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Role::findOrCreate('Admin', 'web');
    $this->admin = User::factory()->create();
    $this->admin->assignRole('Admin');
    $this->actingAs($this->admin);
});

test('non-admin cannot access words admin pages', function () {
    $user = User::factory()->create();
    $word = Word::factory()->word('OCEAN')->create();

    $this->actingAs($user)
        ->get('/admin/words')
        ->assertForbidden();

    $this->actingAs($user)
        ->get('/admin/words/create')
        ->assertForbidden();

    $this->actingAs($user)
        ->get("/admin/words/{$word->id}/edit")
        ->assertForbidden();
});

test('guest is redirected to admin login from words page', function () {
    auth()->logout();

    $this->get('/admin/words')
        ->assertRedirect('/admin/login');
});

test('admin panel navigation includes the words tab', function () {
    $this->get('/admin/words')
        ->assertSuccessful()
        ->assertSee('Words')
        ->assertSee('href="'.WordResource::getUrl('index').'"', false);
});

test('admin can view, search, and filter the words table', function () {
    $ocean = Word::factory()->word('OCEAN')->create(['score' => 55.0]);
    $river = Word::factory()->word('RIVER')->create(['score' => 42.0]);
    ClueEntry::factory()->create(['answer' => 'OCEAN', 'status' => ClueEntry::STATUS_APPROVED]);

    Livewire::test(ListWords::class)
        ->assertSuccessful()
        ->assertCanSeeTableRecords([$ocean, $river])
        ->searchTable('OCEAN')
        ->assertCanSeeTableRecords([$ocean])
        ->assertCanNotSeeTableRecords([$river])
        ->searchTable('')
        ->filterTable('has_clues', true)
        ->assertCanSeeTableRecords([$ocean])
        ->assertCanNotSeeTableRecords([$river]);
});

test('admin can create a word with computed length', function () {
    Livewire::test(CreateWord::class)
        ->fillForm([
            'word' => ' zebra ',
            'score' => 60.0,
        ])
        ->call('create')
        ->assertHasNoFormErrors()
        ->assertNotified();

    $word = Word::query()->where('word', 'ZEBRA')->first();

    expect($word)->not->toBeNull()
        ->and($word->length)->toBe(5)
        ->and($word->score)->toBe(60.0);
});

test('creating a word validates letters and uniqueness case-insensitively', function () {
    Word::factory()->word('OCEAN')->create();

    Livewire::test(CreateWord::class)
        ->fillForm([
            'word' => 'ocean',
            'score' => 50,
        ])
        ->call('create')
        ->assertHasFormErrors(['word' => 'unique']);

    Livewire::test(CreateWord::class)
        ->fillForm([
            'word' => 'BAD1',
            'score' => 50,
        ])
        ->call('create')
        ->assertHasFormErrors(['word' => 'regex']);
});

test('admin can edit a word and renaming it updates its clue entries', function () {
    $word = Word::factory()->word('CAT')->create(['score' => 40.0]);
    $clue = ClueEntry::factory()->create(['answer' => 'CAT', 'clue' => 'Feline pet']);
    $otherClue = ClueEntry::factory()->create(['answer' => 'DOG', 'clue' => 'Canine pet']);

    Livewire::test(EditWord::class, ['record' => $word->id])
        ->assertSuccessful()
        ->assertSeeLivewire(ClueEntriesRelationManager::class)
        ->fillForm([
            'word' => 'cats',
            'score' => 55.0,
        ])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertNotified();

    expect($word->fresh())
        ->word->toBe('CATS')
        ->length->toBe(4)
        ->score->toBe(55.0)
        ->and($clue->fresh()->answer)->toBe('CATS')
        ->and($otherClue->fresh()->answer)->toBe('DOG');
});

test('admin can delete a word from its edit page', function () {
    $word = Word::factory()->word('TEMP')->create();

    Livewire::test(EditWord::class, ['record' => $word->id])
        ->callAction(DeleteAction::class)
        ->assertNotified()
        ->assertRedirect();

    $this->assertModelMissing($word);
});

test('word edit page displays only that word’s own clues and lets admin manage them', function () {
    $word = Word::factory()->word('OCEAN')->create();
    $pendingClue = ClueEntry::factory()->create([
        'answer' => 'OCEAN',
        'clue' => 'Vast body of salt water',
        'status' => ClueEntry::STATUS_PENDING,
    ]);
    $otherClue = ClueEntry::factory()->create([
        'answer' => 'RIVER',
        'clue' => 'Flowing stream',
        'status' => ClueEntry::STATUS_APPROVED,
    ]);

    $this->get(WordResource::getUrl('edit', ['record' => $word]))
        ->assertSuccessful()
        ->assertSee('Vast body of salt water')
        ->assertDontSee('Flowing stream');

    Livewire::test(ClueEntriesRelationManager::class, [
        'ownerRecord' => $word,
        'pageClass' => EditWord::class,
    ])
        ->assertSuccessful()
        ->assertCanSeeTableRecords([$pendingClue])
        ->assertCanNotSeeTableRecords([$otherClue])
        ->callAction(TestAction::make('approve')->table($pendingClue))
        ->assertNotified();

    expect($pendingClue->fresh())
        ->status->toBe(ClueEntry::STATUS_APPROVED)
        ->reviewed_by->toBe($this->admin->id);

    Livewire::test(ClueEntriesRelationManager::class, [
        'ownerRecord' => $word,
        'pageClass' => EditWord::class,
    ])
        ->callAction(TestAction::make(CreateAction::class)->table(), [
            'clue' => 'Deep blue expanse',
            'status' => ClueEntry::STATUS_APPROVED,
        ])
        ->assertHasNoFormErrors()
        ->assertNotified();

    $createdClue = ClueEntry::query()
        ->where('answer', 'OCEAN')
        ->where('clue', 'Deep blue expanse')
        ->first();

    expect($createdClue)->not->toBeNull()
        ->and($createdClue->user_id)->toBe($this->admin->id)
        ->and($createdClue->status)->toBe(ClueEntry::STATUS_APPROVED)
        ->and($createdClue->reviewed_by)->toBe($this->admin->id);

    Livewire::test(ClueEntriesRelationManager::class, [
        'ownerRecord' => $word,
        'pageClass' => EditWord::class,
    ])
        ->callAction(TestAction::make(EditAction::class)->table($createdClue), [
            'clue' => 'Atlantic or Pacific',
            'status' => ClueEntry::STATUS_APPROVED,
        ])
        ->assertHasNoFormErrors()
        ->assertNotified();

    expect($createdClue->fresh()->clue)->toBe('Atlantic or Pacific');

    Livewire::test(ClueEntriesRelationManager::class, [
        'ownerRecord' => $word,
        'pageClass' => EditWord::class,
    ])
        ->callAction(TestAction::make(DeleteAction::class)->table($createdClue))
        ->assertNotified();

    $this->assertModelMissing($createdClue);
});
