<?php

declare(strict_types=1);

use Lusen\Support\Labels;

afterEach(fn () => Labels::reset());

it('answers in english until told otherwise', function (): void {
    expect(Labels::get('responses'))->toBe('Responses')
        ->and(Labels::separator())->toBe(' — ')
        ->and(Labels::get('version', ['version' => '2.1']))->toBe('Version 2.1.');
});

it('takes the words a site configures, and only those', function (): void {
    Labels::use(['responses' => 'Përgjigjet', 'separator' => ': ', 7 => 'ignored', 'copy' => null]);

    expect(Labels::get('responses'))->toBe('Përgjigjet')
        ->and(Labels::separator())->toBe(': ')
        ->and(Labels::get('copy'))->toBe('Copy');
});

it('labels the four derived version statuses and shows a configured word as written', function (): void {
    Labels::use(['status_preview' => 'në provë']);

    expect(Labels::status('preview'))->toBe('në provë')
        ->and(Labels::status('current'))->toBe('current')
        ->and(Labels::status('parallel'))->toBe('parallel');
});

it('returns the key for a word it does not know, so a typo shows rather than hides', function (): void {
    expect(Labels::get('no_such_label'))->toBe('no_such_label');
});
