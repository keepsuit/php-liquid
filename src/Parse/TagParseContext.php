<?php

namespace Keepsuit\Liquid\Parse;

use Keepsuit\Liquid\Nodes\BodyNode;

class TagParseContext
{
    protected ParseContext $parseContext;

    /** @internal */
    public function __construct(
        public readonly string $tag,
        public readonly TokenStream $params,
        public readonly ?BodyNode $body = null,
    ) {}

    /** @internal */
    public function setParseContext(ParseContext $parseContext): static
    {
        $this->parseContext = $parseContext;

        return $this;
    }

    public function getParseContext(): ParseContext
    {
        return $this->parseContext;
    }
}
