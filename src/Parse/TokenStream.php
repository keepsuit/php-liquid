<?php

namespace Keepsuit\Liquid\Parse;

use Closure;
use Keepsuit\Liquid\Exceptions\SyntaxException;
use Keepsuit\Liquid\Nodes\Variable;

/**
 * @phpstan-import-type Argument from ArgumentParser
 * @phpstan-import-type Expression from ExpressionParser
 */
class TokenStream
{
    protected int $start;

    protected int $cursor = 0;

    protected int $end;

    // The parsers take the stream per call instead of holding it: a back
    // reference would keep every stream and its tokens alive until the cycle
    // collector runs.
    protected ?ExpressionParser $expressionParser = null;

    protected ?ArgumentParser $argumentParser = null;

    protected ?VariableParser $variableParser = null;

    /** @internal */
    public function __construct(
        /** @var Token[] */
        protected array $tokens,
        protected ?string $source = null,
        int $start = 0,
        ?int $end = null,
    ) {
        $this->start = $start;
        $this->cursor = $start;
        $this->end = $end ?? count($tokens);
    }

    /**
     * @phpstan-impure
     *
     * @throws SyntaxException
     */
    public function jump(int $offset): void
    {
        $newCursor = $this->cursor + $offset;

        if ($newCursor < $this->start || $newCursor > $this->end) {
            throw new SyntaxException("Invalid jump offset: $offset");
        }

        $this->cursor = $newCursor;
    }

    public function look(TokenType $type, int $offset = 0): bool
    {
        $index = $this->cursor + $offset;

        $token = match (true) {
            $index >= $this->start && $index < $this->end => $this->tokens[$index] ?? null,
            default => null
        };

        if ($token === null) {
            return false;
        }

        return $token->type === $type;
    }

    /**
     * @throws SyntaxException
     */
    public function next(): Token
    {
        return $this->consume();
    }

    /**
     * @phpstan-impure
     *
     * @throws SyntaxException
     */
    public function consume(?TokenType $type = null): Token
    {
        $token = match (true) {
            $this->cursor < $this->end => $this->tokens[$this->cursor] ?? null,
            default => null
        };

        $this->cursor++;

        if ($token === null) {
            throw SyntaxException::unexpectedEndOfTemplate();
        }

        if ($type !== null && $token->type !== $type) {
            throw SyntaxException::unexpectedTokenType($type, $token->type);
        }

        return $token;
    }

    public function consumeOrFalse(TokenType $type): Token|false
    {
        $token = match (true) {
            $this->cursor < $this->end => $this->tokens[$this->cursor] ?? null,
            default => null
        };

        if ($token === null || $token->type !== $type) {
            return false;
        }

        $this->cursor++;

        return $token;
    }

    /**
     * @throws SyntaxException
     */
    public function id(string $identifier): Token
    {
        $token = $this->consume(TokenType::Identifier);

        if ($token->data !== $identifier) {
            throw SyntaxException::unexpectedIdentifier($identifier, $token->data);
        }

        return $token;
    }

    public function idOrFalse(string $identifier): Token|false
    {
        $token = match (true) {
            $this->cursor < $this->end => $this->tokens[$this->cursor] ?? null,
            default => null
        };

        if ($token === null || $token->type !== TokenType::Identifier || $token->data !== $identifier) {
            return false;
        }

        $this->cursor++;

        return $token;
    }

    /**
     * @param  TokenType|Closure(Token $token):bool  $check
     *
     * @throws SyntaxException
     */
    public function sliceUntil(Closure|TokenType $check): TokenStream
    {
        $start = $this->cursor;
        $cursor = $start;
        $end = $this->end;
        $tokens = $this->tokens;

        if ($check instanceof TokenType) {
            while ($cursor < $end && $tokens[$cursor]->type !== $check) {
                $cursor++;
            }
        } else {
            while ($cursor < $end && ! $check($tokens[$cursor])) {
                $cursor++;
            }
        }

        $this->cursor = $cursor;

        return new TokenStream($tokens, $this->source, $start, $cursor);
    }

    public function current(): ?Token
    {
        return match (true) {
            $this->cursor < $this->end => $this->tokens[$this->cursor] ?? null,
            default => null
        };
    }

    public function isEnd(): bool
    {
        return $this->cursor >= $this->end;
    }

    /**
     * @throws SyntaxException
     */
    public function assertEnd(): void
    {
        if ($this->isEnd()) {
            return;
        }

        $token = $this->current();
        assert($token !== null);
        throw SyntaxException::unexpectedToken($token);
    }

    /**
     * @return Expression
     *
     * @phpstan-impure
     *
     * @throws SyntaxException
     */
    public function expression(): mixed
    {
        return ($this->expressionParser ??= new ExpressionParser)->parseExpression($this);
    }

    /**
     * @throws SyntaxException
     */
    public function simpleVariableName(): string
    {
        return $this->consume(TokenType::Identifier)->data;
    }

    /**
     * @return Argument
     *
     * @throws SyntaxException
     */
    public function argument(): mixed
    {
        return ($this->argumentParser ??= new ArgumentParser)->parseArgument($this);
    }

    public function variable(): Variable
    {
        return ($this->variableParser ??= new VariableParser)->parseVariable($this);
    }

    public function toArray(): array
    {
        return array_slice($this->tokens, $this->start, $this->end - $this->start);
    }
}
