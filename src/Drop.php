<?php

namespace Keepsuit\Liquid;

use Keepsuit\Liquid\Concerns\ContextAware;
use Keepsuit\Liquid\Contracts\IsContextAware;
use Keepsuit\Liquid\Exceptions\UndefinedDropMethodException;
use Keepsuit\Liquid\Support\DropMemberType;
use Keepsuit\Liquid\Support\DropMetadata;
use Keepsuit\Liquid\Support\Str;

class Drop implements IsContextAware
{
    use ContextAware;

    private ?DropMetadata $metadata = null;

    private array $cache = [];

    protected function liquidMethodMissing(string $name): mixed
    {
        throw new UndefinedDropMethodException($name);
    }

    public function toArray(): array
    {
        $result = [];

        foreach ($this->serializableMembers() as $key => $member) {
            $result[$key] = $this->{$member};
        }

        return $result;
    }

    /**
     * Members read by toArray(), keyed by the name they are exported under.
     *
     * @return array<string, string>
     */
    protected function serializableMembers(): array
    {
        $metadata = $this->getMetadata();
        $members = [];

        foreach ([...$metadata->properties, ...$metadata->dynamicProperties, ...$metadata->invokableMethods] as $member) {
            $members[Str::snake($member)] = $member;
        }

        return $members;
    }

    public function __toString(): string
    {
        return get_class($this);
    }

    public function __get(string $name): mixed
    {
        $metadata = $this->getMetadata();
        $resolution = $metadata->resolveStaticMember($name);

        if ($resolution !== null) {
            if ($resolution->type === DropMemberType::Property) {
                return $this->{$resolution->name};
            }

            if ($resolution->cacheable && array_key_exists($resolution->name, $this->cache)) {
                return $this->cache[$resolution->name];
            }

            $result = $this->{$resolution->name}();

            if ($resolution->cacheable) {
                $this->cache[$resolution->name] = $result;
            }

            return $result;
        }

        foreach ($metadata->possibleNames($name) as $methodName) {
            try {
                return $this->liquidMethodMissing($methodName);
            } catch (UndefinedDropMethodException) {
            }
        }

        if (isset($this->context) && $this->context->options->strictVariables) {
            throw new UndefinedDropMethodException($name);
        }

        return null;
    }

    /** @internal */
    protected function getMetadata(): DropMetadata
    {
        return $this->metadata ??= DropMetadata::init($this);
    }
}
