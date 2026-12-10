<?php

use Keepsuit\Liquid\Nodes\Range;
use Keepsuit\Liquid\Nodes\RangeSlice;

test('range slices match array slices including negative offsets and lengths', function (int $start, int $end) {
    $range = new Range($start, $end);
    $values = $range->toArray();

    foreach ([PHP_INT_MIN, -12, -5, -1, 0, 1, 4, 8, 12, PHP_INT_MAX] as $offset) {
        foreach ([null, PHP_INT_MIN, -12, -5, -1, 0, 1, 4, 12, PHP_INT_MAX] as $length) {
            expect($range->slice($offset, $length))->toBe(array_slice($values, $offset, $length));
        }
    }
})->with([
    [-4, 4], [7, 3],
    [PHP_INT_MIN, PHP_INT_MIN + 5], [PHP_INT_MAX - 5, PHP_INT_MAX],
]);

test('range slices handle intervals whose full length exceeds PHP_INT_MAX', function () {
    $range = new Range(PHP_INT_MIN, PHP_INT_MAX);

    expect($range->slice(0, 3))->toBe([PHP_INT_MIN, PHP_INT_MIN + 1, PHP_INT_MIN + 2])
        ->and($range->slice(PHP_INT_MAX, 3))->toBe([-1, 0, 1])
        ->and($range->slice(PHP_INT_MIN, 3))->toBe([0, 1, 2])
        ->and($range->slice(-2))->toBe([PHP_INT_MAX - 1, PHP_INT_MAX])
        ->and($range->slice(PHP_INT_MAX, PHP_INT_MIN))->toBe([-1]);
});

test('range iteration matches array slices', function (int $start, int $end) {
    $range = new Range($start, $end);

    foreach ([PHP_INT_MIN, -12, -1, 0, 1, 4, 12, PHP_INT_MAX] as $offset) {
        foreach ([null, PHP_INT_MIN, -5, -1, 0, 1, 4, PHP_INT_MAX] as $length) {
            $slice = array_slice($range->toArray(), $offset, $length);
            $segment = $range->iterate($offset, $length);
            $values = $segment === [] ? [] : iterator_to_array($segment, false);

            expect($values)->toBe($slice)
                ->and(count($segment))->toBe(count($slice));

            if ($segment instanceof RangeSlice) {
                expect(iterator_to_array($segment->reverse(), false))->toBe(array_reverse($slice))
                    ->and(count($segment->reverse()))->toBe(count($slice));
            }
        }
    }
})->with([
    [-4, 4], [7, 3], [-2000, 2000],
    [PHP_INT_MIN, PHP_INT_MIN + 5], [PHP_INT_MAX - 5, PHP_INT_MAX],
]);

test('only large range selections are iterated lazily', function () {
    $range = new Range(1, 5000);

    expect($range->iterate(0))->toBeInstanceOf(RangeSlice::class)
        ->and($range->iterate(0, 10))->toBe(range(1, 10));
});

test('range slices saturate their count at PHP_INT_MAX', function () {
    expect(count(new RangeSlice(PHP_INT_MIN, PHP_INT_MAX)))->toBe(PHP_INT_MAX)
        ->and(count(new RangeSlice(PHP_INT_MAX, PHP_INT_MIN)))->toBe(PHP_INT_MAX);
});
