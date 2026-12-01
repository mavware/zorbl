<?php

it('switches hero copy on mobile when toggling between Build and Solve', function () {
    $page = visit('/')->on()->mobile()->assertNoJavaScriptErrors();

    $page->assertSee('Build a crossword')
        ->assertSee('in ten minutes.')
        ->assertDontSee('Solve a crossword')
        ->click('Solve')
        ->assertSee('Solve a crossword')
        ->assertSee('right now.')
        ->assertDontSee('in ten minutes.')
        ->click('Build')
        ->assertSee('Build a crossword')
        ->assertSee('in ten minutes.')
        ->assertDontSee('Solve a crossword');
});

it('keeps the build hero headline on desktop when toggling to Solve', function () {
    $page = visit('/')->resize(1280, 900)->assertNoJavaScriptErrors();

    $page->assertSee('Build a crossword')
        ->click('Solve')
        ->assertSee('Build a crossword')
        ->assertSee('Browse tons of puzzles.')
        ->assertDontSee('Solve a crossword');
});
