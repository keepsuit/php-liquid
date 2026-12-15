<?php

namespace Keepsuit\Liquid\Support;

use Keepsuit\Liquid\Attributes\Hidden;
use Keepsuit\Liquid\Contracts\IsContextAware;
use Keepsuit\Liquid\Exceptions\InvalidArgumentException;
use Keepsuit\Liquid\Exceptions\UndefinedFilterException;
use Keepsuit\Liquid\Exceptions\UndefinedVariableException;
use Keepsuit\Liquid\Filters\FiltersProvider;
use Keepsuit\Liquid\Render\RenderContext;

class FilterRegistry
{
    /**
     * @var array<string,array{0:FiltersProvider,1:string,2:list<string>|null}>
     */
    protected array $filters = [];

    /**
     * @param  class-string<FiltersProvider>  $filtersClass
     */
    public function register(string $filtersClass): static
    {
        if (! class_exists($filtersClass)) {
            throw new InvalidArgumentException("Filter class $filtersClass does not exist.");
        }

        $filters = $this->extractFiltersFromClass($filtersClass);

        $instance = new $filtersClass;
        foreach ($filters as $filter => $method) {
            // A variadic parameter collects any keyword argument, so its names are not checked.
            $namedParameters = $method->isVariadic() ? null : array_map(
                fn (\ReflectionParameter $parameter) => $parameter->getName(),
                array_slice($method->getParameters(), 1),
            );

            $this->filters[$filter] = [$instance, $method->getName(), $namedParameters];
        }

        return $this;
    }

    /**
     * Filters this provider had overridden are not restored.
     *
     * @param  class-string<FiltersProvider>  $filtersClass
     */
    public function delete(string $filtersClass): static
    {
        if (! class_exists($filtersClass)) {
            return $this;
        }

        // Class names are case-insensitive, but ::class comparison is not.
        $canonicalClass = (new \ReflectionClass($filtersClass))->getName();
        foreach ($this->filters as $key => [$provider]) {
            if ($provider::class === $canonicalClass) {
                unset($this->filters[$key]);
            }
        }

        return $this;
    }

    /**
     * @return string[]
     */
    public function all(): array
    {
        return array_keys($this->filters);
    }

    public function has(string $filter): bool
    {
        return isset($this->filters[$filter]);
    }

    /**
     * @throws InvalidArgumentException|UndefinedFilterException|UndefinedVariableException
     */
    public function invoke(RenderContext $context, string $filterName, mixed $value, array $args = []): mixed
    {
        $filter = $this->filters[$filterName] ?? null;

        if ($filter !== null) {
            if ($args !== [] && ! array_is_list($args)) {
                $this->assertNamedArguments($filterName, $filter[2], $args);
            }

            try {
                $instance = $filter[0];
                $method = $filter[1];

                if ($instance instanceof IsContextAware) {
                    $instance->setContext($context);
                }

                return $instance->{$method}($value, ...$args);
            } catch (\TypeError $e) {
                if ($value instanceof UndefinedVariable) {
                    throw new UndefinedVariableException($value->variableName);
                }

                throw $e;
            }
        }

        if ($context->options->strictFilters) {
            throw new UndefinedFilterException($filterName);
        }

        return $value;
    }

    /**
     * @param  list<string>|null  $namedParameters
     *
     * @throws InvalidArgumentException
     */
    protected function assertNamedArguments(string $filterName, ?array $namedParameters, array $args): void
    {
        if ($namedParameters === null) {
            return;
        }

        $positionalCount = count(array_filter(array_keys($args), is_int(...)));

        foreach (array_keys($args) as $argument) {
            if (is_int($argument)) {
                continue;
            }

            $position = array_search($argument, $namedParameters, true);

            if ($position === false) {
                throw new InvalidArgumentException(sprintf('Unknown named argument "%s" for filter "%s".', $argument, $filterName));
            }

            if ($position < $positionalCount) {
                throw new InvalidArgumentException(sprintf('Named argument "%s" for filter "%s" is already given by position.', $argument, $filterName));
            }
        }
    }

    /**
     * @param  class-string<FiltersProvider>  $filtersClass
     * @return array<string,\ReflectionMethod>
     */
    protected function extractFiltersFromClass(string $filtersClass): array
    {
        $filters = [];

        $reflection = new \ReflectionClass($filtersClass);
        foreach ($reflection->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
            if (str_starts_with($method->getName(), '__')) {
                continue;
            }

            if ($method->isStatic()) {
                continue;
            }

            if ($method->getAttributes(Hidden::class) !== []) {
                continue;
            }

            $filters[Str::snake($method->getName())] = $method;
        }

        return $filters;
    }
}
