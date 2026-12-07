<?php

use App\Models\Crossword;
use App\Models\DailyPuzzle;
use App\Models\PuzzleAttempt;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

beforeEach(function (): void {
    Cache::forget('marketing.welcome_stats');
    Cache::forget('daily_puzzle_id:'.today()->toDateString());
    Cache::forget('daily_puzzle_auto_id:'.today()->toDateString());
});

test('welcome page renders for guests with hero, register CTA, and SEO meta', function () {
    $response = $this->get('/');

    $response->assertOk()
        ->assertSee('Build a crossword in 10 minutes', false)
        ->assertSee('Create your free account', false)
        ->assertSee(route('register'), false)
        ->assertSee('<meta name="description"', false)
        ->assertSee('<meta property="og:title"', false)
        ->assertSee('<meta name="twitter:card"', false);
});

test('welcome page promotes the reference libraries and crossword tools', function () {
    $response = $this->get('/');

    $response->assertOk()
        ->assertSee('Free reference tools', false)
        ->assertSee('Words', false)
        ->assertSee('Clues', false)
        ->assertSee('Crossword Maker', false)
        ->assertSee('File Converter', false)
        ->assertSee('PDF Printer', false)
        ->assertSee('File Validator', false)
        ->assertSee(route('words.index'), false)
        ->assertSee(route('clues.index'), false)
        ->assertSee(route('tools.maker'), false)
        ->assertSee(route('tools.convert'), false)
        ->assertSee(route('tools.pdf'), false)
        ->assertSee(route('tools.validate'), false);
});

test('the home route sends signed-in users to their dashboard', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/')
        ->assertRedirect(route('crosswords.index'));
});

test('the home route shows the welcome page to guests', function () {
    $this->get('/')
        ->assertOk()
        ->assertSee('Create your free account', false);
});

test('signed-in users can still open the welcome page at /welcome', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/welcome')
        ->assertOk()
        ->assertSee('Go to dashboard', false)
        ->assertDontSee('Create your free account', false);

    $this->get(route('welcome'))->assertOk();
});

test('trust strip is hidden when stats are below the credibility floor', function () {
    $response = $this->get('/');

    // "constructors" appears in feature/FAQ copy too; assert against
    // phrases that only live in the stats strip.
    $response->assertOk()
        ->assertDontSee('puzzles published', false)
        ->assertDontSee('solves this week', false);
});

test('trust strip renders stats that clear the credibility floor', function () {
    $constructor = User::factory()->create();
    Crossword::factory()->count(50)->for($constructor)->create(['is_published' => true]);

    $response = $this->get('/');

    $response->assertOk()
        ->assertSee('puzzles published', false)
        ->assertSee('50', false);
});

test('welcome page shows the puzzle of the day card', function () {
    $constructor = User::factory()->create(['name' => 'Ada Lovelace']);
    $crossword = Crossword::factory()->published()->for($constructor)->create([
        'title' => 'Daily Delight',
    ]);

    DailyPuzzle::create([
        'date' => today(),
        'crossword_id' => $crossword->id,
    ]);

    // The card is a Livewire component that navigates via wire:click rather than
    // an href; solver routing is covered by the puzzle-card component tests.
    $response = $this->get('/');

    $response->assertOk()
        ->assertSee('Puzzle of the Day', false)
        ->assertSee('Daily Delight', false)
        ->assertSee('Ada Lovelace', false);
});

test('low solve counts are suppressed even when other stats appear', function () {
    $constructor = User::factory()->create();
    Crossword::factory()->count(50)->for($constructor)->create(['is_published' => true]);

    // 10 completed solves — below the 50 floor, must be hidden.
    PuzzleAttempt::factory()->count(10)->create([
        'is_completed' => true,
        'completed_at' => now()->subDay(),
    ]);

    $response = $this->get('/');

    $response->assertOk()
        ->assertSee('puzzles published', false)
        ->assertDontSee('solves this week', false);
});

test('welcome view renders the file converter card and footer link', function () {
    $response = $this->get(route('welcome'));

    $response->assertOk()
        ->assertSee('File Converter', false)
        ->assertSee('Convert a file', false)
        ->assertSee(route('tools.convert'), false);
});
