<?php

use Keepsuit\Liquid\Parse\ParseContext;
use Keepsuit\Liquid\Parse\TokenType;
use Keepsuit\Liquid\Performance\Support\StorefrontTheme;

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

test('offsets of strings, numbers, punctuation and ranges in a tag', function () {
    expect(tokenOffsets('{% for i in (1..3) limit: 2 %}{% assign s = "a b" | f: -1.5, x[0] %}'))->toBe([
        ['BlockStart', '{%'],
        ['Identifier', 'for'],
        ['Identifier', 'i'],
        ['Identifier', 'in'],
        ['OpenRound', '('],
        ['Number', '1'],
        ['DotDot', '..'],
        ['Number', '3'],
        ['CloseRound', ')'],
        ['Identifier', 'limit'],
        ['Colon', ':'],
        ['Number', '2'],
        ['BlockEnd', '%}'],
        ['BlockStart', '{%'],
        ['Identifier', 'assign'],
        ['Identifier', 's'],
        ['Equals', '='],
        ['String', '"a b"'],
        ['Pipe', '|'],
        ['Identifier', 'f'],
        ['Colon', ':'],
        ['Number', '-1.5'],
        ['Comma', ','],
        ['Identifier', 'x'],
        ['OpenSquare', '['],
        ['Number', '0'],
        ['CloseSquare', ']'],
        ['BlockEnd', '%}'],
    ]);
});

test('offsets skip comments', function () {
    $source = "{% comment %} {{ a }} {% endcomment %}b{% # note %}{% liquid\n comment\n it's\n endcomment\n echo c\n%}";

    expect(tokenOffsets($source))->toBe([
        ['TextData', 'b'],
        ['BlockStart', '{%'],
        ['Identifier', 'liquid'],
        ['Identifier', 'echo'],
        ['Identifier', 'c'],
        ['BlockEnd', '%}'],
    ]);
});

test('a parse context can tokenize more than once', function () {
    $context = new ParseContext;

    $first = $context->tokenize('{{ a }}');
    $second = $context->tokenize('b {{ c }}');

    expect(array_map(fn ($token) => $token->offset, $first->toArray()))->toBe([0, 3, 5]);
    expect(array_map(fn ($token) => $token->offset, $second->toArray()))->toBe([0, 2, 5, 7]);
});

/**
 * sha1 of each template source and of main's "type|data|lineNumber" token lines, recorded at c23dc2b.
 *
 * @return array<string, array{string, string}>
 */
function storefrontTokensOnMain(): array
{
    return [
        'layout.theme' => ['277ca074018fac1dbad01f90058bf254c2d01ecc', 'b35b6eaab65d88ede62ab1263d1b98f6521c4a5c'],
        'snippets.collection.filters' => ['dc4cd2bf8a3b8b2b3e33270037552fe7bf358aa2', '011cdcf25c1827c50f2b96fb251dbfde5595feb8'],
        'snippets.collection.grid' => ['b3f83a03946ce55529de930ae67b1e0f80ff8d56', 'e3c35ddc7085e96668543025b986a2c921d0f5b2'],
        'snippets.collection.header' => ['0c0c900127042cdfd64ff26b6a6c40d0a3828681', '9c13db383e724ae95e5fb1cd89b6dd9248e7f5fe'],
        'snippets.collection.toolbar' => ['b6bad4eefedbbc57debc943dfd18fb247b55a7b8', '429e7747ac9eeeb7ebfccf20e5ffcf9e7912a230'],
        'snippets.index.featured_products' => ['6098dcc6de6a49659d5ed2d8b65358114a56f7ab', '48b68401539431dce29da6447bccd1ae5820a0ad'],
        'snippets.index.hero' => ['028780ec3147fb8174e5386cb40287db33f75f80', 'd359d875abe7e7c5e766708a13b3896aa4f3b3b2'],
        'snippets.index.journal' => ['77518cac68e390d237e17888a27fb3e2e32cc39e', '8c3e7a204881202d38f3ba54212f2e8d85145519'],
        'snippets.page.content' => ['0d8c342ba9e30d4309ab8c3aa7b04c0d24852bf7', 'b690fccde1e8abaadc6f6f035492834c14eb8ae7'],
        'snippets.page.header' => ['fdb96836cf3f827daf6d0240440c2ce2c5f3db3c', '4361d0d56982aa8e98f675e193f12b8833c9aea0'],
        'snippets.product.badges' => ['93f25e0fa3bad167dee7bf47ad36a9b171bcddd7', 'c0c8ed536fdd9b35b96a529abdedceb15923ce76'],
        'snippets.product.card' => ['92b8fbd0a205bc9dfcc81d5e11da2cb042cbc559', 'c738b57d3b2e4ca13d5410ff4d98e0c60e7fdd49'],
        'snippets.product.detail' => ['03bfe5a265dec67a13aaa44f4f99fc8402f66fe8', '5e0a3e397b3cff2b2f121396cbcacd00d7bca119'],
        'snippets.product.gallery' => ['da11802310a6315da1cb031be22dd10968a6cb1d', '5ec488e7c8ab780fc6db75242253af314e1c12a4'],
        'snippets.product.pricing' => ['3895a3bd6e8aec0b074cf9b6f77f78287fc7aadc', 'da2c27c580da50983f25342403957e2b497117a7'],
        'snippets.product.specs' => ['c2c0c110432ca1e51bd40c1fd31db774aa72b193', '6cc1620da02b6d5a105b6659f822e5c1943c0927'],
        'snippets.product.variant_picker' => ['b73ec9bdb11aa833e03b32edd9a1a5044b4160c7', 'ecf8cbba42ca4e357995de7b419d1691434cceed'],
        'snippets.shared.breadcrumbs' => ['f008c2274a6bcaf605eb36cdcbc3791adb636000', 'b17312263c9b6d08a56ca3efce7747370c4e3b8d'],
        'snippets.shared.button' => ['ea51d91fb77ea77fd69330f4045bf05b1423b856', '76714e42091c4b8affb4279a412e167907cd4f2e'],
        'snippets.shared.icon' => ['e54a9aaea1d0d3ee434177988c8269f8be73a64a', '7eb6a7f19b38ec228e3385d818242db1897d156d'],
        'snippets.shared.meta_tags' => ['fd7056f3f189a444ee16982cff7a8477ea898d65', 'd8dda5e074e3ad0f2e57cad77f7087003af6ea58'],
        'snippets.shared.newsletter' => ['31dc6a9e31f784d529efc7d7b6087edad9fb0a69', 'ae20aebfd39f5991389d6f9d695015dfadf48933'],
        'snippets.shared.price' => ['be8f2bdcf58e448574449344a8d22514cb9ddc61', 'ed955237bf55a11cc6bb396f5031d26b09e3c0af'],
        'snippets.shared.site_footer' => ['d9ddcbd1722c2a3f33d70c049bdfa45fcf0df4e8', 'b1c9989d31a18ebe91abbf99273964753fd66271'],
        'snippets.shared.site_header' => ['356eb620a946996103a7c64faf35d5fabc024b60', '20b78d02bb3d5e6a5d1c03c76897b2eb4ba5f0c6'],
        'templates.collection' => ['616f10d84f06735def80b8157b4fe02c0327a864', 'a5ab3d9bb1ac5577a2ca1534b02fb47e834f0aee'],
        'templates.index' => ['4067ce2c9db0765cf4b23e984924c31332f415f0', '7452c8b292da617ce4e3982af9953265b1ab2a46'],
        'templates.page' => ['541922ef842a6992267da8f71f20cc68babce0c4', 'bf58720528d8337cbf767d489f8383e4ba2e83fb'],
        'templates.product' => ['812605f0cc91b30a5a118e718fa5d307fbdb7ac2', 'ff6991c00b2a380d970288b337104c9b20e93719'],
    ];
}

test('storefront theme tokens point at their source and match main', function () {
    $recorded = storefrontTokensOnMain();
    $environment = StorefrontTheme::environment();
    $comparedWithMain = 0;

    foreach (StorefrontTheme::templateNames() as $name) {
        $source = StorefrontTheme::templateSource($name);
        $normalized = str_replace(["\r\n", "\r"], "\n", $source);

        $lines = [];
        $previousOffset = -1;

        foreach ($environment->newParseContext()->tokenize($source)->toArray() as $token) {
            $candidates = match ($token->type) {
                TokenType::VariableStart => ['{{'],
                TokenType::BlockStart => ['{%'],
                TokenType::VariableEnd => ['}}', '-}}'],
                TokenType::BlockEnd => ['%}', '-%}'],
                default => [$token->data],
            };
            $matching = array_filter($candidates, fn (string $text) => substr($normalized, $token->offset, strlen($text)) === $text);

            expect($matching)->not->toBeEmpty("{$name}: {$token->type->name} at {$token->offset}");
            expect($token->offset)->toBeGreaterThan($previousOffset, "{$name}: offsets must increase");

            $previousOffset = $token->offset;
            $lines[] = $token->type->name.'|'.$token->data.'|'.$token->lineNumber;
        }

        // A template edited since the record has no main output to compare with.
        if (($recorded[$name][0] ?? null) === sha1($source)) {
            expect(sha1(implode("\n", $lines)))->toBe($recorded[$name][1], "{$name}: type, data or lineNumber differ from main");
            $comparedWithMain++;
        }
    }

    expect($comparedWithMain)->toBeGreaterThan(0);
});
