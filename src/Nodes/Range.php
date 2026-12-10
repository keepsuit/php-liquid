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
     * Apply array_slice semantics before allocating the selected values.
     *
     * @return list<int>
     */
    public function slice(int $offset, ?int $length = null): array
    {
        $bounds = $this->sliceBounds($offset, $length);

        return $bounds === null ? [] : range($bounds[0], $bounds[1]);
    }

    /**
     * Like slice(), but large selections are yielded lazily so loops never allocate the range.
     * An empty selection stays [] because compiled templates test segments against it.
     *
     * @return RangeSlice|list<int>
     */
    public function iterate(int $offset, ?int $length = null, bool $reversed = false): RangeSlice|array
    {
        $bounds = $this->sliceBounds($offset, $length);

        if ($bounds === null) {
            return [];
        }

        [$first, $last] = $bounds;
        // Small selections iterate faster as plain arrays than through a generator.
        if ($last - $first < 1024) {
            return $reversed ? range($last, $first) : range($first, $last);
        }

        return new RangeSlice($first, $last, $reversed);
    }

    /**
     * @return array{int, int}|null
     */
    private function sliceBounds(int $offset, ?int $length): ?array
    {
        if ($this->start > $this->end || $length === 0) {
            return null;
        }

        if ($offset >= 0) {
            if ($this->start > PHP_INT_MAX - $offset) {
                return null;
            }
            $first = $this->start + $offset;
        } else {
            // -(PHP_INT_MIN + 1) is representable, unlike -PHP_INT_MIN.
            $distance = -($offset + 1);
            $first = $this->end < PHP_INT_MIN + $distance
                ? $this->start
                : max($this->start, $this->end - $distance);
        }

        $last = $this->end;
        if ($length !== null && $length > 0) {
            $distance = $length - 1;
            if ($first <= PHP_INT_MAX - $distance) {
                $last = min($last, $first + $distance);
            }
        } elseif ($length !== null) {
            $distance = -($length + 1);
            if ($last <= PHP_INT_MIN + $distance) {
                return null;
            }
            $last = $last - $distance - 1;
        }

        return $first > $last ? null : [$first, $last];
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
