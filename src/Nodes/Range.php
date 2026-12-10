<?php

namespace Keepsuit\Liquid\Nodes;

use Keepsuit\Liquid\Render\RenderContext;

/**
 * @implements \IteratorAggregate<int, int>
 */
class Range extends Node implements \IteratorAggregate
{
    public function __construct(
        public readonly int $start,
        public readonly int $end,
    ) {}

    public function render(RenderContext $context): string
    {
        return sprintf('%d..%d', $this->start, $this->end);
    }

    /**
     * @return list<int>
     */
    public function toArray(): array
    {
        return $this->start > $this->end ? [] : range($this->start, $this->end);
    }

    /**
     * Apply array_slice semantics without allocating the range. Large selections are
     * yielded lazily; an empty one stays [] because compiled templates test segments against it.
     *
     * @return RangeSlice|list<int>
     */
    public function slice(int $offset, ?int $length = null): RangeSlice|array
    {
        if ($this->start > $this->end || $length === 0) {
            return [];
        }

        // Each sum is checked against PHP_INT_MIN/MAX first, so bounds never overflow to float.
        if ($offset >= 0 && $this->start > PHP_INT_MAX - $offset) {
            return [];
        }
        $first = match (true) {
            $offset >= 0 => $this->start + $offset,
            $this->end < PHP_INT_MIN - ($offset + 1) => $this->start,
            default => max($this->start, $this->end + ($offset + 1)),
        };
        $last = match (true) {
            $length === null => $this->end,
            $length > 0 => $first > PHP_INT_MAX - ($length - 1) ? $this->end : min($this->end, $first + ($length - 1)),
            $this->end < PHP_INT_MIN - $length => null,
            default => $this->end + $length,
        };

        if ($last === null || $first > $last) {
            return [];
        }

        // Up to 64Ki values (~1 MB) iterate faster as a plain array than through a generator.
        if ($last - $first < 65536) {
            return range($first, $last);
        }

        return new RangeSlice($first, $last);
    }

    /**
     * Saturates at PHP_INT_MAX so huge ranges can be measured without allocating them.
     */
    public function length(): int
    {
        if ($this->start > $this->end) {
            return 0;
        }

        if ($this->start <= 0 && $this->end >= PHP_INT_MAX + $this->start) {
            return PHP_INT_MAX;
        }

        return $this->end - $this->start + 1;
    }

    /**
     * @return \Traversable<int, int>
     */
    public function getIterator(): \Traversable
    {
        return new \ArrayIterator($this->toArray());
    }

    public function debugLabel(): string
    {
        return sprintf('(%s..%s)', $this->start, $this->end);
    }
}
