<?php

namespace Keepsuit\Liquid\Parse;

use Keepsuit\Liquid\Exceptions\StackLevelException;
use Keepsuit\Liquid\Exceptions\SyntaxException;
use Keepsuit\Liquid\Nodes\BracketKey;
use Keepsuit\Liquid\Nodes\Literal;
use Keepsuit\Liquid\Nodes\RangeLookup;
use Keepsuit\Liquid\Nodes\VariableLookup;

/**
 * @phpstan-type Expression string|int|float|bool|Literal|VariableLookup|RangeLookup|null
 *
 * @internal
 */
class ExpressionParser
{
    private int $depth = 0;

    protected const LITERALS = [
        'nil' => null,
        'null' => null,
        '' => null,
        'true' => true,
        'false' => false,
        'blank' => Literal::Blank,
        'empty' => Literal::Empty,
    ];

    /**
     * @return Expression
     *
     * @throws SyntaxException
     */
    public function parseExpression(TokenStream $tokenStream): mixed
    {
        $token = $tokenStream->current();

        if ($token === null) {
            return null;
        }

        if (++$this->depth > ParseContext::MAX_DEPTH) {
            throw StackLevelException::nestingTooDeep();
        }

        try {
            return match ($token->type) {
                TokenType::OpenRound => $this->parseRange($tokenStream),
                TokenType::String => $this->parseString($tokenStream),
                TokenType::Number => $this->parseNumber($tokenStream),
                TokenType::Identifier => array_key_exists($token->data, self::LITERALS) ? $this->parseLiteral($tokenStream) : $this->parseVariable($tokenStream),
                TokenType::VariableEnd => null,
                default => throw SyntaxException::invalidExpression($token->data),
            };
        } finally {
            $this->depth--;
        }
    }

    protected function parseVariable(TokenStream $tokenStream): VariableLookup
    {
        $name = $tokenStream->consume(TokenType::Identifier)->data;
        $lookups = $this->parseVariableLookups($tokenStream, $name);

        return new VariableLookup(
            name: $name,
            lookups: $lookups,
        );
    }

    /**
     * @throws SyntaxException
     */
    protected function parseVariableLookups(TokenStream $tokenStream, string $variableName): array
    {
        $lookups = [];

        while (true) {
            if ($tokenStream->consumeOrFalse(TokenType::Dot)) {
                $lookups[] = $tokenStream->consume(TokenType::Identifier)->data;

                continue;
            }
            if ($tokenStream->consumeOrFalse(TokenType::OpenSquare)) {
                $expression = $tokenStream->expression();
                $lookups[] = match (true) {
                    is_string($expression) && in_array($expression, VariableLookup::FILTER_METHODS, true) => new BracketKey($expression),
                    is_string($expression), is_int($expression), $expression instanceof VariableLookup => $expression,
                    default => throw new SyntaxException(sprintf('Invalid variable lookup: %s[%s]', $variableName, match (true) {
                        $expression instanceof Literal => $expression->value,
                        $expression instanceof RangeLookup => $expression->toString(),
                        is_bool($expression) => $expression ? 'true' : 'false',
                        $expression === null => 'nil',
                        default => (string) $expression
                    })),
                };
                $tokenStream->consume(TokenType::CloseSquare);

                continue;
            }

            break;
        }

        return $lookups;
    }

    protected function parseRange(TokenStream $tokenStream): RangeLookup
    {
        try {
            $tokenStream->consume(TokenType::OpenRound);

            $start = $tokenStream->expression();
            $tokenStream->consume(TokenType::DotDot);
            $end = $tokenStream->expression();

            $tokenStream->consume(TokenType::CloseRound);
        } catch (SyntaxException $exception) {
            throw new SyntaxException('Invalid range syntax, correct syntax is (start..end)');
        }

        return new RangeLookup($start, $end);
    }

    /**
     * The lexer keeps the surrounding quotes on String tokens and refuses to
     * close one with a different quote, so stripping the outer bytes is enough.
     */
    protected function parseString(TokenStream $tokenStream): string
    {
        return substr($tokenStream->consume(TokenType::String)->data, 1, -1);
    }

    protected function parseNumber(TokenStream $tokenStream): int|float
    {
        $token = $tokenStream->consume(TokenType::Number);

        return str_contains($token->data, '.') ? (float) $token->data : (int) $token->data;
    }

    protected function parseLiteral(TokenStream $tokenStream): mixed
    {
        $token = $tokenStream->consume(TokenType::Identifier);

        return self::LITERALS[$token->data];
    }
}
