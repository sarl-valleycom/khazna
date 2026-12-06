<?php

use App\Support\GuessLimiter;
use App\Support\ShortCode;
use Illuminate\Support\Facades\RateLimiter;

// The counting shared by the login code and the attendance page.

beforeEach(function () {
    RateLimiter::clear('guess-address');
    RateLimiter::clear('guess-all');
});

function guessLimiter(): GuessLimiter
{
    return new GuessLimiter([
        'guess-address' => [3, 60, GuessLimiter::ADDRESS],
        'guess-all' => [5, 60, GuessLimiter::ALL],
    ]);
}

test('a wrong code keeps its count and a right one gives it back', function () {
    $wrong = guessLimiter();
    expect($wrong->begin())->toBeNull();
    $wrong->failed();

    $right = guessLimiter();
    expect($right->begin())->toBeNull();
    $right->refund();

    expect((int) RateLimiter::attempts('guess-address'))->toBe(1)
        ->and((int) RateLimiter::attempts('guess-all'))->toBe(1);
});

test('a try at a reached limit is refused without being counted', function () {
    RateLimiter::increment('guess-address', 60, 3);

    $limiter = guessLimiter();

    expect($limiter->begin())->toBe('guess-address')
        ->and($limiter->scope('guess-address'))->toBe(GuessLimiter::ADDRESS)
        ->and((int) RateLimiter::attempts('guess-address'))->toBe(3)
        ->and((int) RateLimiter::attempts('guess-all'))->toBe(0);
});

test('the wrong code that reaches a site-wide limit is the one that reports it', function () {
    RateLimiter::increment('guess-all', 60, 4);

    // The 5th wrong code reaches the limit: reported once.
    $fifth = guessLimiter();
    expect($fifth->begin())->toBeNull()
        ->and($fifth->failed())->toBe(['guess-all']);

    // From then on code entry is paused, and nothing more is reported.
    expect(guessLimiter()->begin())->toBe('guess-all');
});

test('a reached address limit is not reported as a site-wide pause', function () {
    RateLimiter::increment('guess-address', 60, 2);

    $limiter = guessLimiter();
    expect($limiter->begin())->toBeNull()
        ->and($limiter->failed())->toBe([]);
});

test('short codes are never easy to guess', function () {
    foreach (range(1, 200) as $try) {
        expect(ShortCode::isTooEasy(ShortCode::random(4)))->toBeFalse();
    }

    foreach (['1111', '0000', '1234', '6789', '9876', '3210', '123456'] as $easy) {
        expect(ShortCode::isTooEasy($easy))->toBeTrue();
    }

    foreach (['4821', '1243', '9078', '482913'] as $fine) {
        expect(ShortCode::isTooEasy($fine))->toBeFalse();
    }
});
