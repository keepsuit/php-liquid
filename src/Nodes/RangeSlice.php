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
        $low = min($this->from, $this->to);
        $high = max($this->from, $this->to);

        // Saturates instead of overflowing to float when the span exceeds PHP_INT_MAX.
        return $low <= 0 && $high >= PHP_INT_MAX + $low ? PHP_INT_MAX : max(1, $high - $low + 1);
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
