<?php

namespace Keepsuit\Liquid\Nodes;

/**
 * Integers between two inclusive bounds, yielded one at a time.
 *
 * @internal
 *
 * @implements \IteratorAggregate<int, int>
 */
final class RangeSlice implements \Countable, \IteratorAggregate
{
    public function __construct(
        public readonly int $first,
        public readonly int $last,
        public readonly bool $reversed = false,
    ) {}

    public function count(): int
    {
        // Range::length() is never negative; max() only proves it to PHPStan.
        return max(0, (new Range($this->first, $this->last))->length());
    }

    /**
     * @return \Generator<int, int>
     */
    public function getIterator(): \Generator
    {
        [$value, $stop, $step] = $this->reversed ? [$this->last, $this->first, -1] : [$this->first, $this->last, 1];

        // Compare before stepping so PHP_INT_MAX/PHP_INT_MIN bounds never overflow to float.
        while (true) {
            yield $value;

            if ($value === $stop) {
                return;
            }

            $value += $step;
        }
    }
}
