<?php

namespace Keepsuit\Liquid\Parse;

use Keepsuit\Liquid\Exceptions\SyntaxException;

/**
 * @phpstan-import-type Expression from ExpressionParser
 *
 * @phpstan-type Argument array<string, Expression>|Expression
 *
 * @internal
 */
class ArgumentParser
{
    /**
     * @return Argument
     *
     * @throws SyntaxException
     */
    public function parseArgument(TokenStream $tokenStream): mixed
    {
        if ($tokenStream->isEnd()) {
            throw SyntaxException::unexpectedEndOfTemplate();
        }

        if (
            $tokenStream->look(TokenType::Identifier)
            && $tokenStream->look(TokenType::Colon, 1)
        ) {
            $identifier = $tokenStream->consume(TokenType::Identifier);
            $tokenStream->consume(TokenType::Colon);

            return [$identifier->data => $this->parseRequiredExpression($tokenStream)];
        }

        return $this->parseRequiredExpression($tokenStream);
    }

    /**
     * @return Expression
     *
     * @throws SyntaxException
     */
    protected function parseRequiredExpression(TokenStream $tokenStream): mixed
    {
        if ($tokenStream->isEnd() || $tokenStream->look(TokenType::VariableEnd)) {
            throw SyntaxException::unexpectedEndOfTemplate();
        }

        return $tokenStream->expression();
    }
}
