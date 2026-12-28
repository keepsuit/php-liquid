<?php

namespace Keepsuit\Liquid\Support;

use Closure;
use InvalidArgumentException;
use Traversable;

/**
 * @internal
 */
class Arr
{
    public static function first(array $array, ?Closure $callback = null, mixed $default = null): mixed
    {
        if (is_null($callback)) {
            if (empty($array)) {
                return $default instanceof Closure ? $default() : $default;
            }

            foreach ($array as $item) {
                return $item;
            }
        }

        foreach ($array as $key => $value) {
            if ($callback($value, $key)) {
                return $value;
            }
        }

        return $default instanceof Closure ? $default() : $default;
    }

    public static function has(array $array, string $key): bool
    {
        return array_key_exists($key, $array);
    }

    public static function set(array &$array, string|int $key, mixed $value): array
    {
        // A key without a path is the common case and needs no walking: scope
        // assignment goes through here for every loop variable and every partial.
        if (! str_contains((string) $key, '.')) {
            $array[$key] = $value;

            return $array;
        }

        $keys = explode('.', (string) $key);

        foreach ($keys as $i => $key) {
            if (count($keys) === 1) {
                break;
            }

            unset($keys[$i]);

            // If the key doesn't exist at this depth, we will just create an empty array
            // to hold the next value, allowing us to create the arrays to hold final
            // values at the correct depth. Then we'll keep digging into the array.
            if (! isset($array[$key]) || ! is_array($array[$key])) {
                $array[$key] = [];
            }

            $array = &$array[$key];
        }

        $lastKey = array_shift($keys);
        assert($lastKey !== null);

        $array[$lastKey] = $value;

        return $array;
    }

    public static function flatten(array $array, float $depth = INF): array
    {
        $result = [];

        foreach ($array as $item) {
            if (! is_array($item)) {
                $result[] = $item;
            } else {
                $values = $depth === 1.0
                    ? array_values($item)
                    : static::flatten($item, $depth - 1);

                foreach ($values as $value) {
                    $result[] = $value;
                }
            }
        }

        return $result;
    }

    public static function compact(array $array, Closure|string|null $callbackOrProperty = null): array
    {
        $filterCallback = match (true) {
            $callbackOrProperty === null => fn (mixed $item) => $item !== null,
            $callbackOrProperty instanceof Closure => $callbackOrProperty,
            default => fn (mixed $item, mixed $key) => static::valueGetter($item, $key, $callbackOrProperty) !== null,
        };

        return array_values(Arr::filter($array, $filterCallback));
    }

    public static function unique(array $array, Closure|string|null $callbackOrProperty = null): array
    {
        $result = array_unique($callbackOrProperty === null ? [...$array] : Arr::map($array, $callbackOrProperty));

        foreach (array_keys($result) as $key) {
            $result[$key] = $array[$key];
        }

        return array_values($result);
    }

    public static function map(array $array, Closure|string $callbackOrProperty): array
    {
        $result = [];

        foreach ($array as $key => $value) {
            $result[$key] = static::valueGetter($value, $key, $callbackOrProperty);
        }

        return $result;
    }

    /**
     * Run an associative map over each of the items.
     *
     * The callback should return an associative array with a single key/value pair.
     *
     * @template TKey
     * @template TValue
     * @template TMapWithKeysKey of array-key
     * @template TMapWithKeysValue
     *
     * @param  array<TKey, TValue>  $array
     * @param  Closure(TValue, TKey): array<TMapWithKeysKey, TMapWithKeysValue>  $callback
     * @return array<TMapWithKeysKey, TMapWithKeysValue>
     */
    public static function mapWithKeys(array $array, Closure $callback): array
    {
        $result = [];

        foreach ($array as $key => $value) {
            $assoc = $callback($value, $key);

            foreach ($assoc as $mapKey => $mapValue) {
                $result[$mapKey] = $mapValue;
            }
        }

        return $result;
    }

    public static function filter(array $array, Closure|string $callbackOrProperty): array
    {
        $result = [];

        foreach ($array as $key => $value) {
            if (static::valueGetter($value, $key, $callbackOrProperty)) {
                $result[$key] = $value;
            }
        }

        return $result;
    }

    public static function from(iterable $array): array
    {
        return match (true) {
            $array instanceof Traversable => iterator_to_array($array),
            default => $array
        };
    }

    /**
     * Normalises a value iterated by `for`, `tablerow` and `render ... for`: hashes iterate as key/value pairs,
     * strings iterate once, non-iterables are empty.
     */
    public static function fromCollection(mixed $collection): array
    {
        return match (true) {
            $collection instanceof UndefinedVariable => throw $collection->toException(),
            is_array($collection) && ! array_is_list($collection) => array_map(null, array_keys($collection), $collection),
            is_iterable($collection) => iterator_to_array($collection),
            is_string($collection) => $collection === '' ? [] : [$collection],
            default => [],
        };
    }

    protected static function valueGetter(mixed $value, mixed $key, Closure|string $callbackOrProperty): mixed
    {
        if ($value instanceof Closure) {
            $value = $value();
        }

        $response = match (true) {
            $callbackOrProperty instanceof Closure => $callbackOrProperty($value, $key),
            is_array($value) && ! ($value !== [] && array_is_list($value)) => $value[$callbackOrProperty] ?? null,
            is_object($value) => $value->$callbackOrProperty ?? null,
            default => throw new InvalidArgumentException(sprintf('Cannot get value %s from array or object %s', $callbackOrProperty, json_encode($value)))
        };

        return $response instanceof Closure ? $response() : $response;
    }

    public static function last(array $array): mixed
    {
        if (empty($array)) {
            return null;
        }

        return array_values($array)[count($array) - 1];
    }
}
