<?php

namespace Keepsuit\Liquid\Support;

use Keepsuit\Liquid\Attributes\Cache;
use Keepsuit\Liquid\Attributes\DropDynamicProperties;
use Keepsuit\Liquid\Attributes\Expose;
use Keepsuit\Liquid\Attributes\Hidden;
use Keepsuit\Liquid\Drop;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;

/**
 * @internal
 */
final class DropMetadata
{
    /**
     * @var array<string,mixed>
     */
    protected static array $cache = [];

    /** @var array<string,true> keyed by lowercased method name */
    protected static array $dropBaseMethods;

    /** @var array<class-string<Drop>,array<string,true>> */
    public static array $hiddenProperties = [];

    /** @var array<string,list<string>> */
    private array $possibleNames = [];

    /** @var array<string,DropMemberResolution|null>
     */
    private array $staticResolution = [];

    public function __construct(
        /** @var list<string> */
        public readonly array $invokableMethods = [],
        /** @var list<string> */
        public readonly array $cacheableMethods = [],
        /** @var list<string> */
        public readonly array $properties = [],
        /** @var list<string> */
        public readonly array $dynamicProperties = [],
    ) {}

    /**
     * @return list<string>
     */
    public function possibleNames(string $name): array
    {
        return $this->possibleNames[$name] ?? Str::remember($this->possibleNames, $name, array_values(array_unique([
            $name,
            Str::camel($name),
            Str::snake($name),
        ])));
    }

    public function resolveStaticMember(string $name): ?DropMemberResolution
    {
        if (array_key_exists($name, $this->staticResolution)) {
            return $this->staticResolution[$name];
        }

        $possibleNames = $this->possibleNames($name);

        foreach ($possibleNames as $propertyName) {
            if (in_array($propertyName, $this->properties, true)) {
                return Str::remember($this->staticResolution, $name, DropMemberResolution::property($propertyName));
            }
        }

        foreach ($possibleNames as $methodName) {
            if (in_array($methodName, $this->invokableMethods, true)) {
                return Str::remember($this->staticResolution, $name, DropMemberResolution::method(
                    $methodName,
                    in_array($methodName, $this->cacheableMethods, true)
                ));
            }
        }

        return Str::remember($this->staticResolution, $name, null);
    }

    /**
     * Public properties marked #[Hidden], keyed by name.
     *
     * @return array<string,true>
     */
    public static function hiddenProperties(Drop $drop): array
    {
        return self::$hiddenProperties[$drop::class] ??= array_fill_keys(array_map(
            fn (ReflectionProperty $property) => $property->getName(),
            array_filter(
                (new ReflectionClass($drop))->getProperties(ReflectionProperty::IS_PUBLIC),
                fn (ReflectionProperty $property) => $property->getAttributes(Hidden::class) !== []
            )
        ), true);
    }

    public static function init(Drop $drop): DropMetadata
    {
        if (isset(self::$cache[get_class($drop)])) {
            return self::$cache[get_class($drop)];
        }

        self::$dropBaseMethods ??= array_fill_keys(array_map(
            fn (ReflectionMethod $method) => strtolower($method->getName()),
            (new ReflectionClass(Drop::class))->getMethods(ReflectionMethod::IS_PUBLIC)
        ), true);

        $classReflection = new ReflectionClass($drop);

        $builtinInterfaceMethods = [];
        foreach ($classReflection->getInterfaces() as $interface) {
            if ($interface->isInternal()) {
                foreach ($interface->getMethods() as $method) {
                    $builtinInterfaceMethods[strtolower($method->getName())] = true;
                }
            }
        }

        $publicMethods = array_filter(
            $classReflection->getMethods(ReflectionMethod::IS_PUBLIC),
            fn (ReflectionMethod $method) => ! $method->isStatic()
                && $method->getAttributes(Hidden::class) === []
                && ! isset(self::$dropBaseMethods[strtolower($method->getName())])
                && ($method->getAttributes(Expose::class) !== [] || ! isset($builtinInterfaceMethods[strtolower($method->getName())]))
                && ! str_starts_with($method->getName(), '__')
                && $method->getNumberOfParameters() === 0
        );

        $invokableMethods = array_map(
            fn (ReflectionMethod $method) => $method->getName(),
            $publicMethods
        );

        $cacheableMethods = array_map(
            fn (ReflectionMethod $method) => $method->getName(),
            array_filter(
                $publicMethods,
                fn (ReflectionMethod $method) => $method->getAttributes(Cache::class) !== []
            )
        );

        $publicProperties = array_map(
            fn (ReflectionProperty $property) => $property->getName(),
            array_filter(
                $classReflection->getProperties(ReflectionProperty::IS_PUBLIC),
                fn (ReflectionProperty $property) => $property->getAttributes(Hidden::class) === []
            )
        );

        $dynamicProperties = array_unique(array_merge(...array_map(fn (\ReflectionAttribute $attribute) => $attribute->newInstance()->properties, [
            ...$classReflection->getAttributes(DropDynamicProperties::class),
            ...$classReflection->getMethod('liquidMethodMissing')->getAttributes(DropDynamicProperties::class),
        ])));

        return self::$cache[get_class($drop)] = new DropMetadata(
            invokableMethods: array_values($invokableMethods),
            cacheableMethods: array_values($cacheableMethods),
            properties: array_values($publicProperties),
            dynamicProperties: array_values($dynamicProperties),
        );
    }
}
