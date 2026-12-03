<?php

use App\Filament\Resources\ClueEntries\Pages\ListClueEntries;
use App\Filament\Resources\Words\WordResource;
use App\Models\ClueEntry;
use App\Models\User;
use App\Models\Word;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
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

test('admin can load the clue entries list with its status tabs', function () {
    $pending = ClueEntry::factory()->create(['status' => ClueEntry::STATUS_PENDING]);
    $approved = ClueEntry::factory()->create(['status' => ClueEntry::STATUS_APPROVED]);

    Livewire::test(ListClueEntries::class)
        ->assertSuccessful()
        ->assertSee('Pending review')
        ->assertSee('Approved')
        ->assertCanSeeTableRecords([$pending])
        ->assertCanNotSeeTableRecords([$approved]);
});

test('switching tabs filters clue entries by status', function () {
    $pending = ClueEntry::factory()->create(['status' => ClueEntry::STATUS_PENDING]);
    $approved = ClueEntry::factory()->create(['status' => ClueEntry::STATUS_APPROVED]);

    Livewire::test(ListClueEntries::class)
        ->set('activeTab', 'approved')
        ->assertCanSeeTableRecords([$approved])
        ->assertCanNotSeeTableRecords([$pending])
        ->set('activeTab', 'all')
        ->assertCanSeeTableRecords([$pending, $approved]);
});

test('the pending clue table shows 50 entries per page by default', function () {
    ClueEntry::factory()->count(51)->create(['status' => ClueEntry::STATUS_PENDING]);

    $component = Livewire::test(ListClueEntries::class)
        ->assertCountTableRecords(51)
        ->assertSet('tableRecordsPerPage', 50);

    expect($component->instance()->getTableRecords())->toHaveCount(50);
});

test('admin can delete a pending clue written by another user from its row', function () {
    $pending = ClueEntry::factory()->create(['status' => ClueEntry::STATUS_PENDING]);

    Livewire::test(ListClueEntries::class)
        ->assertActionVisible(TestAction::make(DeleteAction::class)->table($pending))
        ->callAction(TestAction::make(DeleteAction::class)->table($pending))
        ->assertNotified();

    $this->assertModelMissing($pending);
});

test('non-admin users still cannot delete clues written by others', function () {
    $clue = ClueEntry::factory()->create();

    expect(User::factory()->create()->can('delete', $clue))->toBeFalse()
        ->and($clue->user->can('delete', $clue))->toBeTrue();
});

test('admin can bulk delete pending clues written by other users', function () {
    $pending = ClueEntry::factory()->count(2)->create(['status' => ClueEntry::STATUS_PENDING]);

    Livewire::test(ListClueEntries::class)
        ->selectTableRecords($pending)
        ->assertActionVisible(TestAction::make(DeleteBulkAction::class)->table()->bulk())
        ->callAction(TestAction::make(DeleteBulkAction::class)->table()->bulk())
        ->assertNotified();

    $pending->each(fn (ClueEntry $clue) => $this->assertModelMissing($clue));
});

test('the clue column shows the full clue without truncating', function () {
    $longClue = str_repeat('A very long and winding clue ', 5).'that ends here';
    ClueEntry::factory()->create(['clue' => $longClue, 'status' => ClueEntry::STATUS_PENDING]);

    Livewire::test(ListClueEntries::class)
        ->assertSee($longClue);
});

test('admin can edit a clue written by another user from its row', function () {
    $entry = ClueEntry::factory()->create(['answer' => 'CAT', 'clue' => 'Cat nap spot', 'status' => ClueEntry::STATUS_PENDING]);

    Livewire::test(ListClueEntries::class)
        ->assertActionVisible(TestAction::make(EditAction::class)->table($entry))
        ->callAction(TestAction::make(EditAction::class)->table($entry), [
            'answer' => ' cat ',
            'clue' => '  Feline pet  ',
        ])
        ->assertHasNoFormErrors()
        ->assertNotified();

    $entry->refresh();

    expect($entry->answer)->toBe('CAT')
        ->and($entry->clue)->toBe('Feline pet')
        ->and($entry->quality_issues)->toBeNull();
});

test('editing a clue validates the answer and clue', function () {
    $entry = ClueEntry::factory()->create(['status' => ClueEntry::STATUS_PENDING]);

    Livewire::test(ListClueEntries::class)
        ->callAction(TestAction::make(EditAction::class)->table($entry), [
            'answer' => 'NOT OK1',
            'clue' => '',
        ])
        ->assertHasFormErrors(['answer' => 'regex', 'clue' => 'required']);
});

test('admin can sort clue entries by the number of quality issues', function () {
    $clean = ClueEntry::factory()->create(['status' => ClueEntry::STATUS_PENDING]);
    $oneIssue = ClueEntry::factory()->create(['status' => ClueEntry::STATUS_PENDING]);
    $twoIssues = ClueEntry::factory()->create(['status' => ClueEntry::STATUS_PENDING]);

    $issue = ['code' => 'answer_in_clue', 'severity' => 'error', 'message' => 'Clue contains the answer'];

    ClueEntry::query()->whereKey($clean)->update(['quality_issues' => null]);
    ClueEntry::query()->whereKey($oneIssue)->update(['quality_issues' => json_encode([$issue])]);
    ClueEntry::query()->whereKey($twoIssues)->update(['quality_issues' => json_encode([$issue, $issue])]);

    Livewire::test(ListClueEntries::class)
        ->sortTable('quality_issues')
        ->assertCanSeeTableRecords([$clean, $oneIssue, $twoIssues], inOrder: true)
        ->sortTable('quality_issues', 'desc')
        ->assertCanSeeTableRecords([$twoIssues, $oneIssue, $clean], inOrder: true);
});

test('clicking a word in the clues table links to the word edit page', function () {
    $word = Word::factory()->word('OCEAN')->create();
    $linkedEntry = ClueEntry::factory()->create(['answer' => 'OCEAN', 'status' => ClueEntry::STATUS_PENDING]);
    $unlinkedEntry = ClueEntry::factory()->create(['answer' => 'UNLISTED', 'status' => ClueEntry::STATUS_PENDING]);

    $editUrl = WordResource::getUrl('edit', ['record' => $word]);

    Livewire::test(ListClueEntries::class)
        ->assertTableColumnExists('answer')
        ->assertSeeHtml("href=\"{$editUrl}\"")
        ->assertCanSeeTableRecords([$linkedEntry, $unlinkedEntry]);
});
