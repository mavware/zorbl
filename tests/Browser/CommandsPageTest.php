<?php

use App\Filament\Pages\Commands;
use App\Models\User;
use Spatie\Permission\Models\Role;

beforeEach(function (): void {
    Role::findOrCreate('Admin', 'web');
});

it('auto-fills width and height when clicking a missing template size in the modal', function (): void {
    $admin = User::factory()->create();
    $admin->assignRole('Admin');

    $this->actingAs($admin);

    $page = visit(Commands::getUrl())
        ->click('button:has-text("Run templates:generate")')
        ->assertPresent('[data-test="missing-template-sizes"] button[data-size="7×9"]')
        ->click('[data-test="missing-template-sizes"] button[data-size="7×9"]');

    $width = $page->script('document.querySelector(\'input[wire\\\\:model="mountedActions.0.data.width"]\')?.value');
    $height = $page->script('document.querySelector(\'input[wire\\\\:model="mountedActions.0.data.height"]\')?.value');

    expect($width)->toBe('7')
        ->and($height)->toBe('9');

    $page->assertNoJavaScriptErrors();
});
