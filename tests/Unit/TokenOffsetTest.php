<?php

use Keepsuit\Liquid\Parse\TokenType;

/**
 * @return array<int, array{string, string}> [type name, source slice] per token, slice length taken from the expected text
 */
function tokenOffsets(string $source): array
{
    $normalized = str_replace(["\r\n", "\r"], "\n", $source);
    $stream = tokenize($source);
    $result = [];

    while (! $stream->isEnd()) {
        $token = $stream->consume();
        $length = match ($token->type) {
            TokenType::VariableStart, TokenType::BlockStart => 2 + (($normalized[$token->offset + 2] ?? '') === '-' ? 1 : 0),
            TokenType::VariableEnd, TokenType::BlockEnd => ($normalized[$token->offset] === '-' ? 3 : 2),
            default => strlen($token->data),
        };
        $result[] = [$token->type->name, substr($normalized, $token->offset, $length)];
    }

    return $result;
}

test('offsets of text and variable', function () {
    expect(tokenOffsets('ab {{ x }}!'))->toBe([
        ['TextData', 'ab '],
        ['VariableStart', '{{'],
        ['Identifier', 'x'],
        ['VariableEnd', '}}'],
        ['TextData', '!'],
    ]);

    expect(array_map(fn ($token) => $token->offset, tokenize('ab {{ x }}!')->toArray()))
        ->toBe([0, 3, 6, 8, 10]);
});

test('offsets with trim markers on a variable', function () {
    $source = "a  \n{{- x -}}  \n b";
    $tokens = tokenize($source);

    expect($tokens->consume(TokenType::TextData))->offset->toBe(0)->data->toBe('a');
    expect($tokens->consume(TokenType::VariableStart))->offset->toBe(4);
    expect($tokens->consume(TokenType::Identifier))->offset->toBe(8);
    expect($tokens->consume(TokenType::VariableEnd))->offset->toBe(10);
    expect($tokens->consume(TokenType::TextData))->offset->toBe(17)->data->toBe('b');

    expect(substr($source, 4, 3))->toBe('{{-');
    expect(substr($source, 10, 3))->toBe('-}}');
    expect(substr($source, 17))->toBe('b');
});

test('offsets with trim markers on blocks', function () {
    $source = "x \n{%- if a -%}\n  yes  \n{%- endif -%}\n z";

    expect(tokenOffsets($source))->toBe([
        ['TextData', 'x'],
        ['BlockStart', '{%-'],
        ['Identifier', 'if'],
        ['Identifier', 'a'],
        ['BlockEnd', '-%}'],
        ['TextData', 'yes'],
        ['BlockStart', '{%-'],
        ['Identifier', 'endif'],
        ['BlockEnd', '-%}'],
        ['TextData', 'z'],
    ]);
});

test('text right-trimmed by a following trim marker keeps its start', function () {
    $tokens = tokenize("ab  \n{%- if a %}");

    expect($tokens->consume(TokenType::TextData))->offset->toBe(0)->data->toBe('ab');
});

test('offsets of strings, numbers, punctuation and ranges', function () {
    $source = '{{ "a b" | f: -12.5, (1..3) }}';

    expect(tokenOffsets($source))->toBe([
        ['VariableStart', '{{'],
        ['String', '"a b"'],
        ['Pipe', '|'],
        ['Identifier', 'f'],
        ['Colon', ':'],
        ['Number', '-12.5'],
        ['Comma', ','],
        ['OpenRound', '('],
        ['Number', '1'],
        ['DotDot', '..'],
        ['Number', '3'],
        ['CloseRound', ')'],
        ['VariableEnd', '}}'],
    ]);
});

test('offsets of comparisons', function () {
    expect(tokenOffsets('{% if a == b and c != d or e <= f and g <> h and i >= j and k > l and m contains n %}'))
        ->toContain(['Comparison', '=='], ['Comparison', '!='], ['Comparison', '<='], ['Comparison', '<>'], ['Comparison', '>='], ['Comparison', '>'], ['Comparison', 'contains']);
});

test('offset of a raw body', function () {
    $source = '{% raw %} {{ x }} {% endraw %}';
    $tokens = tokenize($source);

    $tokens->consume(TokenType::BlockStart);
    $tokens->consume(TokenType::Identifier);
    expect($tokens->consume(TokenType::BlockEnd))->offset->toBe(7);
    expect($tokens->consume(TokenType::RawData))->offset->toBe(9)->data->toBe(' {{ x }} ');
    expect($tokens->consume(TokenType::BlockStart))->offset->toBe(18);
});

test('offsets refer to the normalized source with CRLF input', function () {
    $source = "a\r\nb\r{{ x }}\r\n{% if y %}";
    $normalized = "a\nb\n{{ x }}\n{% if y %}";

    $tokens = tokenize($source);

    $text = $tokens->consume(TokenType::TextData);
    expect(substr($normalized, $text->offset, strlen($text->data)))->toBe("a\nb\n");

    $start = $tokens->consume(TokenType::VariableStart);
    expect($start->offset)->toBe(4);
    expect(substr($normalized, $start->offset, 2))->toBe('{{');

    $tokens->consume(TokenType::Identifier);
    expect(substr($normalized, $tokens->consume(TokenType::VariableEnd)->offset, 2))->toBe('}}');

    $text = $tokens->consume(TokenType::TextData);
    expect(substr($normalized, $text->offset, 1))->toBe("\n");

    expect(substr($normalized, $tokens->consume(TokenType::BlockStart)->offset, 2))->toBe('{%');
});

test('offsets are bytes, not characters', function () {
    $source = 'àè€ {{ x }}';
    $tokens = tokenize($source);

    expect($tokens->consume(TokenType::TextData))->offset->toBe(0);
    expect($tokens->consume(TokenType::VariableStart))->offset->toBe(strlen('àè€ '))->offset->toBe(8);
    expect($tokens->consume(TokenType::Identifier))->offset->toBe(11);
    expect($tokens->consume(TokenType::VariableEnd))->offset->toBe(13);
});
