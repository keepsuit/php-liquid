<?php

namespace Keepsuit\Liquid\Render;

use ArithmeticError;
use Closure;
use DivisionByZeroError;
use Generator;
use Keepsuit\Liquid\Contracts\CanBeEvaluated;
use Keepsuit\Liquid\Contracts\IsContextAware;
use Keepsuit\Liquid\Contracts\LiquidErrorHandler;
use Keepsuit\Liquid\Contracts\MapsToLiquid;
use Keepsuit\Liquid\Drop;
use Keepsuit\Liquid\Drops\SelfDrop;
use Keepsuit\Liquid\Environment;
use Keepsuit\Liquid\ErrorHandlers\RethrowErrorHandler;
use Keepsuit\Liquid\Exceptions\ArithmeticException;
use Keepsuit\Liquid\Exceptions\InternalException;
use Keepsuit\Liquid\Exceptions\LiquidException;
use Keepsuit\Liquid\Exceptions\ResourceLimitException;
use Keepsuit\Liquid\Exceptions\StackLevelException;
use Keepsuit\Liquid\Exceptions\StandardException;
use Keepsuit\Liquid\Exceptions\UndefinedDropMethodException;
use Keepsuit\Liquid\Interrupts\Interrupt;
use Keepsuit\Liquid\Nodes\BracketKey;
use Keepsuit\Liquid\Nodes\VariableLookup;
use Keepsuit\Liquid\Parse\ParseContext;
use Keepsuit\Liquid\Support\DropMetadata;
use Keepsuit\Liquid\Support\MissingValue;
use Keepsuit\Liquid\Support\OutputsBag;
use Keepsuit\Liquid\Template;
use RuntimeException;
use Throwable;

final class RenderContext
{
    public readonly Environment $environment;

    public readonly ResourceLimits $resourceLimits;

    protected LiquidErrorHandler $errorHandler;

    protected int $baseScopeDepth = 0;

    protected ?string $templateName = null;

    public bool $partial = false;

    /**
     * @var array<array<string, mixed>>
     */
    protected array $scopes;

    /**
     * Values set on dotted paths, by scope depth (0 = outermost scope), root name and path.
     *
     * @var array<int, array<string, array<string, array{0: list<string>, 1: mixed}>>>
     */
    protected array $pathOverrides = [];

    protected ContextSharedState $sharedState;

    /**
     * @var array<string, mixed>
     */
    protected array $dynamicRegisters = [];

    /**
     * @var array<Interrupt>
     */
    protected array $interrupts = [];

    private ?SelfDrop $selfDrop = null;

    private readonly MissingValue $missingValue;

    /** @internal Use Environment::newRenderContext(). */
    public function __construct(
        /**
         * Environment variables only available in the current context
         *
         * @var array<string, mixed>
         */
        protected array $data = [],
        /**
         * Environment variables that are shared with all sub-contexts
         *
         * @var array<string, mixed> $staticEnvironment
         */
        array $staticData = [],
        /**
         * Registers allows to provide/export data or utilities inside tags
         * Registers are not accessible as variables.
         * Registers are shared with all sub-contexts
         *
         * @var array<string, mixed> $registers
         */
        array $registers = [],
        public readonly RenderContextOptions $options = new RenderContextOptions,
        ?ResourceLimits $resourceLimits = null,
        ?Environment $environment = null,
        /**
         * Sub-contexts inherit the parent state; building a fresh one here would
         * merge the environment registers only to have it replaced.
         */
        ?ContextSharedState $sharedState = null,
    ) {
        $this->environment = $environment ?? Environment::default();
        $this->resourceLimits = $resourceLimits ?? ResourceLimits::clone($this->environment->defaultResourceLimits);
        $this->errorHandler = $this->options->rethrowErrors ? new RethrowErrorHandler : $this->environment->errorHandler;

        $this->scopes = [[]];

        $this->sharedState = $sharedState ?? new ContextSharedState(
            staticVariables: $staticData,
            registers: array_merge($this->environment->getRegisters(), $registers),
        );
        $this->missingValue = new MissingValue;
    }

    public function isPartial(): bool
    {
        return $this->partial;
    }

    protected function push(array $newScope = []): void
    {
        array_unshift($this->scopes, $newScope);

        $this->checkOverflow();
    }

    protected function pop(): array
    {
        if (count($this->scopes) === 1) {
            throw new RuntimeException('Cannot pop the outer scope');
        }

        if ($this->pathOverrides !== []) {
            unset($this->pathOverrides[count($this->scopes) - 1]);
        }

        return array_shift($this->scopes) ?? [];
    }

    /** Must be paired with leaveScope(), in a finally block. */
    public function enterScope(): void
    {
        try {
            $this->push();
        } catch (\Throwable $exception) {
            $this->pop();
            throw $exception;
        }
    }

    public function leaveScope(): void
    {
        $this->pop();
    }

    /**
     * @template TResult
     *
     * @param  Closure(RenderContext $context): TResult  $closure
     * @return TResult
     */
    public function stack(Closure $closure)
    {
        $this->push();

        try {
            $result = $closure($this);
        } finally {
            $this->pop();
        }

        return $result;
    }

    /**
     * @param  Closure(RenderContext $context): Generator<string>  $closure
     * @return Generator<string>
     */
    public function streamedStack(Closure $closure)
    {
        $this->push();

        try {
            yield from $closure($this);
        } finally {
            $this->pop();
        }
    }

    public function evaluate(mixed $value): mixed
    {
        while ($value instanceof CanBeEvaluated) {
            $value = $value->evaluate($this);
        }

        return $value;
    }

    /**
     * @param  array<string,mixed>  $values
     */
    public function merge(array $values): void
    {
        $this->scopes[0] = [
            ...$this->scopes[0],
            ...$values,
        ];
    }

    /**
     * A dotted key (e.g. `product.collections`) overrides only that path: the root keeps
     * resolving to its own value, so its other keys stay readable.
     */
    public function set(string $key, mixed $value): void
    {
        if (str_contains($key, '.')) {
            [$name, $path] = explode('.', $key, 2);
            $this->pathOverrides[count($this->scopes) - 1][$name][$path] = [explode('.', $path), $value];

            return;
        }

        if ($this->pathOverrides !== []) {
            unset($this->pathOverrides[count($this->scopes) - 1][$key]);
        }

        $this->scopes[0][$key] = $value;
    }

    /**
     * Depth of the innermost scope defining $key (0 = outermost scope), or -1 when only
     * the render data, static data or nothing defines it.
     */
    protected function scopeDepth(string $key): int
    {
        foreach ($this->scopes as $index => $scope) {
            if (array_key_exists($key, $scope)) {
                return count($this->scopes) - 1 - $index;
            }
        }

        return -1;
    }

    /**
     * Returns the value of the innermost path override matching the start of $lookups,
     * and the lookups left to walk from it.
     *
     * @param  array<string|int|VariableLookup|BracketKey>  $lookups
     * @return array{0: mixed, 1: array<string|int|VariableLookup|BracketKey>}|null
     *
     * @internal
     */
    public function findPathOverride(string $name, array $lookups): ?array
    {
        if ($this->pathOverrides === []) {
            return null;
        }

        $overrides = $this->pathOverrides;
        // An override applies only while $name still resolves to a value from the
        // override's scope or an outer one, not to an inner variable shadowing it.
        $rootDepth = max($this->scopeDepth($name), 0);
        $keys = [];

        krsort($overrides);

        foreach ($overrides as $depth => $byName) {
            if ($depth < $rootDepth) {
                break;
            }

            $match = null;

            foreach ($byName[$name] ?? [] as [$parts, $value]) {
                if (count($parts) > count($lookups) || ($match !== null && count($parts) <= count($match[0]))) {
                    continue;
                }

                foreach ($parts as $i => $part) {
                    $key = $keys[$i] ??= match (true) {
                        $lookups[$i] instanceof VariableLookup => $this->evaluate($lookups[$i]),
                        $lookups[$i] instanceof BracketKey => $lookups[$i]->value,
                        default => $lookups[$i],
                    };

                    if (! (is_string($key) || is_int($key)) || (string) $key !== $part) {
                        continue 2;
                    }
                }

                $match = [$parts, $value];
            }

            if ($match !== null) {
                $value = $this->normalizeValue($match[1]);

                if ($value instanceof IsContextAware) {
                    $value->setContext($this);
                }

                return [$value, array_slice($lookups, count($match[0]))];
            }
        }

        return null;
    }

    public function get(string $key): mixed
    {
        return $this->evaluate(VariableLookup::fromMarkup($key));
    }

    public function has(string $key): bool
    {
        return $this->get($key) !== null;
    }

    /**
     * Resolves $key against the scope chain and returns the innermost value.
     *
     * @return mixed the value, or MissingValue when the key is undefined everywhere
     */
    public function findVariable(string $key): mixed
    {
        // Deliberately not written as a loop over [...$this->scopes, $this->data, ...]:
        // building that list would allocate an array on every variable reference.
        foreach ($this->scopes as $scope) {
            if ($scope !== [] && array_key_exists($key, $scope)) {
                return is_object($value = $scope[$key]) ? $this->resolveVariable($value) : $value;
            }
        }

        if (array_key_exists($key, $this->data)) {
            return is_object($value = $this->data[$key]) ? $this->resolveVariable($value) : $value;
        }

        if (array_key_exists($key, $this->sharedState->staticVariables)) {
            return is_object($value = $this->sharedState->staticVariables[$key]) ? $this->resolveVariable($value) : $value;
        }

        // Fall back to the implicit self drop only when no value was found anywhere.
        return $key === 'self' ? $this->getSelfDrop() : $this->missingValue;
    }

    /**
     * Normalizes a value pulled out of a scope and binds it to this context.
     */
    protected function resolveVariable(mixed $value): mixed
    {
        // Only objects can need either step, and scalars dominate the hot path.
        if (! is_object($value)) {
            return $value;
        }

        $value = $this->normalizeValue($value);

        if ($value instanceof IsContextAware) {
            $value->setContext($this);
        }

        return $value;
    }

    /** @internal */
    public function getSelfDrop(): SelfDrop
    {
        return $this->selfDrop ??= new SelfDrop($this);
    }

    /** @internal */
    public function internalContextLookup(mixed $scope, int|string $key): mixed
    {
        if (is_array($scope)) {
            $value = $scope[$key] ?? (array_key_exists($key, $scope) ? null : $this->missingValue);

            return is_object($value) ? $this->normalizeValue($value) : $value;
        }

        try {
            $value = match (true) {
                // Direct property access would bypass #[Hidden] on public properties.
                $scope instanceof Drop => isset((DropMetadata::$hiddenProperties[$scope::class] ?? DropMetadata::hiddenProperties($scope))[$key]) ? $scope->__get((string) $key) : $scope->{$key},
                is_object($scope) => match (true) {
                    $this->objectHasProperty($scope, (string) $key) => $scope->{$key},
                    $this->objectHasStaticProperty($scope, (string) $key) => $scope::$$key,
                    default => $this->missingValue,
                },
                default => $this->missingValue,
            };
        } catch (UndefinedDropMethodException) {
            return $this->missingValue;
        }

        return is_object($value) ? $this->normalizeValue($value) : $value;
    }

    protected function objectHasProperty(object $object, string $property): bool
    {
        try {
            // Check if the property is a public property
            if (array_key_exists($property, get_object_vars($object))) {
                return true;
            }

            // Check if the property is accessible via __get() and __isset()
            if (isset($object->{$property})) {
                return true;
            }

            return false;
        } catch (Throwable) {
            return false;
        }
    }

    protected function objectHasStaticProperty(object $object, string $property): bool
    {
        $className = get_class($object);
        $staticProperties = get_class_vars($className);

        return array_key_exists($property, $staticProperties);
    }

    public function normalizeValue(mixed $value): mixed
    {
        // Only closures and MapsToLiquid values are normalized or cached.
        if (! $value instanceof Closure && ! $value instanceof MapsToLiquid) {
            return $value;
        }

        if (isset($this->sharedState->computedObjectsCache[$value])) {
            return $this->sharedState->computedObjectsCache[$value];
        }

        if ($value instanceof Closure) {
            return $this->sharedState->computedObjectsCache[$value] ??= $this->normalizeValue($value($this));
        }

        $liquidValue = $value->toLiquid();

        // Check if toLiquid() returns itself
        return $this->sharedState->computedObjectsCache[$value] ??= match (true) {
            $value === $liquidValue => $value,
            default => $this->normalizeValue($liquidValue)
        };
    }

    public function applyFilter(string $filter, mixed $value, array $args = []): mixed
    {
        return $this->environment->filterRegistry->invoke($this, $filter, $value, $args);
    }

    public function getRegister(string $name): mixed
    {
        return $this->dynamicRegisters[$name] ?? $this->sharedState->registers[$name] ?? null;
    }

    public function setRegister(string $name, mixed $value): void
    {
        $this->dynamicRegisters[$name] = $value;
    }

    public function getData(string $name): mixed
    {
        return $this->data[$name] ?? null;
    }

    public function setData(string $name, mixed $value): mixed
    {
        return $this->data[$name] = $value;
    }

    public function setToActiveScope(string $key, mixed $value): array
    {
        $index = count($this->scopes) - 1;

        $this->scopes[$index][$key] = $value;

        return $this->scopes[$index];
    }

    /** @internal */
    public function pushInterrupt(Interrupt $interrupt): void
    {
        $this->interrupts[] = $interrupt;
    }

    /** @internal */
    public function popInterrupt(): ?Interrupt
    {
        return array_pop($this->interrupts);
    }

    public function hasInterrupt(): bool
    {
        return $this->interrupts !== [];
    }

    /**
     * @throws LiquidException
     */
    public function handleError(Throwable $error, ?int $lineNumber = null): string
    {
        $error = match (true) {
            $error instanceof ResourceLimitException => throw $error,
            $error instanceof DivisionByZeroError => new ArithmeticException('divided by 0', previous: $error),
            $error instanceof ArithmeticError => new ArithmeticException($error->getMessage(), previous: $error),
            $error instanceof LiquidException => $error,
            default => new InternalException($error),
        };

        $error->lineNumber = $error->lineNumber ?? $lineNumber;
        $error->templateName = $error->templateName ?? $this->templateName;

        $this->sharedState->errors[] = $error;

        return $this->errorHandler->handle($error);
    }

    public function getErrors(): array
    {
        return $this->sharedState->errors;
    }

    public function getTemplateName(): ?string
    {
        return $this->templateName;
    }

    public function loadPartial(string $templateName): Template
    {
        if ($partial = $this->environment->templatesCache->get($templateName)) {
            return $partial;
        }

        if ($this->options->lazyParsing === false) {
            throw new StandardException(sprintf("The partial '%s' has not be loaded during parsing", $templateName));
        }

        $parseContext = $this->environment->newParseContext();

        $template = $parseContext->loadPartial($templateName);

        $this->sharedState->outputs->merge($template->getState()->outputs);

        return $template;
    }

    public function mergeOutputs(OutputsBag $outputs): RenderContext
    {
        $this->sharedState->outputs->merge($outputs);

        return $this;
    }

    public function getOutputs(): OutputsBag
    {
        return $this->sharedState->outputs;
    }

    /**
     * @throws StackLevelException
     */
    public function newIsolatedSubContext(?string $templateName = null, ?RenderContextOptions $options = null): RenderContext
    {
        $this->checkOverflow();

        if ($options === null || $options === $this->options) {
            // Cloning is much cheaper than construction on the partial hot path.
            // Every per-context property must be reset here.
            $subContext = clone $this;
            $subContext->data = [];
            $subContext->scopes = [[]];
            $subContext->pathOverrides = [];
            $subContext->dynamicRegisters = [];
            $subContext->interrupts = [];
            $subContext->selfDrop = null;
        } else {
            $subContext = new RenderContext(
                options: $options,
                resourceLimits: $this->resourceLimits,
                environment: $this->environment,
                sharedState: $this->sharedState,
            );
        }
        $subContext->baseScopeDepth = $this->baseScopeDepth + 1;
        $subContext->templateName = $templateName;
        $subContext->partial = true;

        return $subContext;
    }

    /**
     * @template TResult
     *
     * @param  string[]  $tags
     * @param  Closure(RenderContext $context): TResult  $closure
     * @return TResult
     */
    public function withDisabledTags(array $tags, Closure $closure)
    {
        foreach ($tags as $tag) {
            $this->sharedState->disabledTags[$tag] = ($this->sharedState->disabledTags[$tag] ?? 0) + 1;
        }

        try {
            $output = $closure($this);
        } finally {
            foreach ($tags as $tag) {
                $this->sharedState->disabledTags[$tag] = max(0, ($this->sharedState->disabledTags[$tag] ?? 0) - 1);
            }
        }

        return $output;
    }

    public function tagDisabled(string $tag): bool
    {
        return ($this->sharedState->disabledTags[$tag] ?? 0) > 0;
    }

    /**
     * @throws StackLevelException
     */
    protected function checkOverflow(): void
    {
        if ($this->baseScopeDepth + count($this->scopes) > ParseContext::MAX_DEPTH) {
            throw StackLevelException::nestingTooDeep();
        }
    }
}
