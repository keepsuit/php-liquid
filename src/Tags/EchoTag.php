<?php

namespace Keepsuit\Liquid\Tags;

use Keepsuit\Liquid\Compiler\CompilerContext;
use Keepsuit\Liquid\Contracts\HasParseTreeVisitorChildren;
use Keepsuit\Liquid\Exceptions\SyntaxException;
use Keepsuit\Liquid\Nodes\Variable;
use Keepsuit\Liquid\Parse\TagParseContext;
use Keepsuit\Liquid\Render\RenderContext;
use Keepsuit\Liquid\Tag;

/**
 * @internal
 */
class EchoTag extends Tag implements HasParseTreeVisitorChildren
{
    protected Variable $variable;

    public function parse(TagParseContext $context): static
    {
        try {
            $this->variable = $context->params->variable();

            $context->params->assertEnd();
        } catch (SyntaxException $e) {
            throw SyntaxException::tagSyntaxException(static::tagName(), 'echo <expression>', $e);
        }

        return $this;
    }

    public static function tagName(): string
    {
        return 'echo';
    }

    public function blank(): bool
    {
        return true;
    }

    public function parseTreeVisitorChildren(): array
    {
        return [$this->variable];
    }

    public function render(RenderContext $context): string
    {
        return $this->variable->render($context);
    }

    /** @internal */
    public function compileNative(CompilerContext $context): void
    {
        $context->writeOutput(Variable::compileRenderEvaluated($context, $this->variable->compileValue($context)));
    }
}
