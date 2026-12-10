<?php

namespace Keepsuit\Liquid\Nodes;

/**
 * Integers from one inclusive bound to the other, yielded one at a time.
 *
 * @internal
 *
 * @implements \IteratorAggregate<int, int>
 */
final class RangeSlice implements \Countable, \IteratorAggregate
{
    public function __construct(
        public readonly int $from,
        public readonly int $to,
    ) {}

    public function reverse(): self
    {
        return new self($this->to, $this->from);
    }

    public function count(): int
    {
        // Range::length() is never negative; max() only proves it to PHPStan.
        return max(0, (new Range(min($this->from, $this->to), max($this->from, $this->to)))->length());
    }

    /**
     * @return \Generator<int, int>
     */
    public function getIterator(): \Generator
    {
        $step = $this->from <= $this->to ? 1 : -1;

        // Compare before stepping so PHP_INT_MAX/PHP_INT_MIN bounds never overflow to float.
        for ($value = $this->from; ; $value += $step) {
            yield $value;

            if ($value === $this->to) {
                return;
            }
        }
    }
}
