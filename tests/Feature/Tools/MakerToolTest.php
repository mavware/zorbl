<?php

test('crossword maker page is publicly accessible without authentication', function () {
    $this->get(route('tools.maker'))
        ->assertOk()
        ->assertSee('Free Online Crossword Maker')
        ->assertSeeLivewire('welcome-builder');
});

test('crossword maker page carries SEO content, matching FAQs, and structured data', function () {
    $html = $this->get(route('tools.maker'))->getContent();

    expect($html)
        ->toContain('<link rel="canonical" href="'.route('tools.maker').'"')
        ->toContain('<meta name="description"')
        ->toContain('"@type":"SoftwareApplication"')
        ->toContain('"@type":"FAQPage"')
        ->toContain('"@type":"BreadcrumbList"')
        ->toContain('How to make a crossword online')
        ->toContain('Frequently asked questions');

    preg_match_all('#<script type="application/ld\+json">(.+?)</script>#s', $html, $m);
    expect($m[1])->not->toBeEmpty();

    $faqBlock = null;
    foreach ($m[1] as $block) {
        $decoded = json_decode($block, true);
        expect(json_last_error())->toBe(JSON_ERROR_NONE);
        if (($decoded['@type'] ?? null) === 'FAQPage') {
            $faqBlock = $decoded;
        }
    }

    expect($faqBlock)->not->toBeNull();
    foreach ($faqBlock['mainEntity'] as $question) {
        expect($html)->toContain($question['name']);
    }
});
