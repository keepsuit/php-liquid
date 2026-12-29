<?php

use Keepsuit\Liquid\Environment;
use Keepsuit\Liquid\Exceptions\ArithmeticException;
use Keepsuit\Liquid\Exceptions\InvalidArgumentException;
use Keepsuit\Liquid\Support\UndefinedVariable;
use Keepsuit\Liquid\Tests\Stubs\BooleanDrop;
use Keepsuit\Liquid\Tests\Stubs\NumberDrop;
use Keepsuit\Liquid\Tests\Stubs\TestDrop;
use Keepsuit\Liquid\Tests\Stubs\ThingWithParamToLiquid;

beforeEach(function () {
    $this->filters = Environment::default()->filterRegistry;
    $this->context = Environment::default()->newRenderContext();
});

test('size', function () {
    expect($this->filters->invoke($this->context, 'size', [1, 2, 3]))->toBe(3);
    expect($this->filters->invoke($this->context, 'size', 'Hello World'))->toBe(11);
    expect($this->filters->invoke($this->context, 'size', []))->toBe(0);
    expect($this->filters->invoke($this->context, 'size', null))->toBe(0);
});

test('downcase', function () {
    expect($this->filters->invoke($this->context, 'downcase', 'Testing'))->toBe('testing');
    expect($this->filters->invoke($this->context, 'downcase', null))->toBe('');
});

test('upcase', function () {
    expect($this->filters->invoke($this->context, 'upcase', 'Testing'))->toBe('TESTING');
    expect($this->filters->invoke($this->context, 'upcase', null))->toBe('');
});

test('slice', function () {
    expect($this->filters->invoke($this->context, 'slice', 'foobar', [1, 3]))->toBe('oob');
    expect($this->filters->invoke($this->context, 'slice', 'foobar', [1, 1000]))->toBe('oobar');
    expect($this->filters->invoke($this->context, 'slice', 'foobar', [1, 0]))->toBe('');
    expect($this->filters->invoke($this->context, 'slice', 'foobar', [1, 1]))->toBe('o');
    expect($this->filters->invoke($this->context, 'slice', 'foobar', [3, 3]))->toBe('bar');
    expect($this->filters->invoke($this->context, 'slice', 'foobar', [-2, 2]))->toBe('ar');
    expect($this->filters->invoke($this->context, 'slice', 'foobar', [-2, 1000]))->toBe('ar');
    expect($this->filters->invoke($this->context, 'slice', 'foobar', [-1]))->toBe('r');
    expect($this->filters->invoke($this->context, 'slice', null, [0]))->toBe('');
    expect($this->filters->invoke($this->context, 'slice', 'foobar', [100, 10]))->toBe('');
    expect($this->filters->invoke($this->context, 'slice', 'foobar', [-100, 10]))->toBe('');
    expect($this->filters->invoke($this->context, 'slice', 'foobar', ['1', '3']))->toBe('oob');
});

test('slice on arrays', function () {
    $input = mb_str_split('foobar');
    expect($this->filters->invoke($this->context, 'slice', $input, [1, 3]))->toBe(['o', 'o', 'b']);
    expect($this->filters->invoke($this->context, 'slice', $input, [1, 1000]))->toBe(['o', 'o', 'b', 'a', 'r']);
    expect($this->filters->invoke($this->context, 'slice', $input, [1, 0]))->toBe([]);
    expect($this->filters->invoke($this->context, 'slice', $input, [1, 1]))->toBe(['o']);
    expect($this->filters->invoke($this->context, 'slice', $input, [3, 3]))->toBe(['b', 'a', 'r']);
    expect($this->filters->invoke($this->context, 'slice', $input, [-2, 2]))->toBe(['a', 'r']);
    expect($this->filters->invoke($this->context, 'slice', $input, [-2, 1000]))->toBe(['a', 'r']);
    expect($this->filters->invoke($this->context, 'slice', $input, [-1]))->toBe(['r']);
    expect($this->filters->invoke($this->context, 'slice', $input, [100, 10]))->toBe([]);
    expect($this->filters->invoke($this->context, 'slice', $input, [-100, 10]))->toBe([]);
});

test('truncate', function () {
    expect($this->filters->invoke($this->context, 'truncate', '1234567890', [7]))->toBe('1234...');
    expect($this->filters->invoke($this->context, 'truncate', '1234567890', [20]))->toBe('1234567890');
    expect($this->filters->invoke($this->context, 'truncate', '1234567890', [0]))->toBe('...');
    expect($this->filters->invoke($this->context, 'truncate', '1234567890'))->toBe('1234567890');
    expect($this->filters->invoke($this->context, 'truncate', '测试测试测试测试', [5]))->toBe('测试...');
    expect($this->filters->invoke($this->context, 'truncate', '1234567890', [5, 1]))->toBe('12341');
});

test('split', function () {
    expect($this->filters->invoke($this->context, 'split', '12~34', ['~']))->toBe(['12', '34']);
    expect($this->filters->invoke($this->context, 'split', 'A? ~ ~ ~ ,Z', ['~ ~ ~']))->toBe(['A? ', ' ,Z']);
    expect($this->filters->invoke($this->context, 'split', 'A?Z', ['~']))->toBe(['A?Z']);
    expect($this->filters->invoke($this->context, 'split', null, [' ']))->toBe([]);
    expect($this->filters->invoke($this->context, 'split', 'A1Z', [1]))->toBe(['A', 'Z']);
});

test('escape', function () {
    expect($this->filters->invoke($this->context, 'escape', '<strong>'))->toBe('&lt;strong&gt;');
    expect($this->filters->invoke($this->context, 'escape', 1))->toBe('1');
    // expect($this->filters->invoke($this->context,'escape',(new DateTime())->setDate(2001, 02, 03)))->toBe('2001-02-03');
    expect($this->filters->invoke($this->context, 'escape', null))->toBeNull;
});

test('escape once', function () {
    expect($this->filters->invoke($this->context, 'escape_once', '&lt;strong&gt;Hulk</strong>'))->toBe('&lt;strong&gt;Hulk&lt;/strong&gt;');
});

test('base64 encode', function () {
    expect($this->filters->invoke($this->context, 'base64_encode', 'one two three'))->toBe('b25lIHR3byB0aHJlZQ==');
    expect($this->filters->invoke($this->context, 'base64_encode', null))->toBe('');
});

test('base64 decode', function () {
    expect($this->filters->invoke($this->context, 'base64_decode', 'b25lIHR3byB0aHJlZQ=='))->toBe('one two three');
    expect($this->filters->invoke($this->context, 'base64_decode', null))->toBe('');
    expect(fn () => $this->filters->invoke($this->context, 'base64_decode', 'invalidbase64'))->toThrow(\Keepsuit\Liquid\Exceptions\InvalidArgumentException::class);
});

test('url encode', function () {
    expect($this->filters->invoke($this->context, 'url_encode', 'foo+1@example.com'))->toBe('foo%2B1%40example.com');
    expect($this->filters->invoke($this->context, 'url_encode', 1))->toBe('1');
    expect($this->filters->invoke($this->context, 'url_encode', null))->toBe('');
});

test('url decode', function () {
    expect($this->filters->invoke($this->context, 'url_decode', 'foo+bar'))->toBe('foo bar');
    expect($this->filters->invoke($this->context, 'url_decode', 'foo%20bar'))->toBe('foo bar');
    expect($this->filters->invoke($this->context, 'url_decode', 'foo%2B1%40example.com'))->toBe('foo+1@example.com');
    expect($this->filters->invoke($this->context, 'url_decode', 1))->toBe('1');
    expect($this->filters->invoke($this->context, 'url_decode', null))->toBe('');
});

test('truncatewords', function () {
    expect($this->filters->invoke($this->context, 'truncatewords', 'one two three', [4]))->toBe('one two three');
    expect($this->filters->invoke($this->context, 'truncatewords', 'one two three', [2]))->toBe('one two...');
    expect($this->filters->invoke($this->context, 'truncatewords', 'one two three'))->toBe('one two three');
    expect($this->filters->invoke($this->context, 'truncatewords', 'Two small (13&#8221; x 5.5&#8221; x 10&#8221; high) baskets fit inside one large basket (13&#8221; x 16&#8221; x 10.5&#8221; high) with cover.', [15]))
        ->toBe('Two small (13&#8221; x 5.5&#8221; x 10&#8221; high) baskets fit inside one large basket (13&#8221;...');
    expect($this->filters->invoke($this->context, 'truncatewords', '测试测试测试测试', [5]))->toBe('测试测试测试测试');
    expect($this->filters->invoke($this->context, 'truncatewords', 'one two three', [2, 1]))->toBe('one two1');
    expect($this->filters->invoke($this->context, 'truncatewords', "one  two\tthree\nfour", [3]))->toBe('one two three...');
    expect($this->filters->invoke($this->context, 'truncatewords', 'one two three four', [2]))->toBe('one two...');
    expect($this->filters->invoke($this->context, 'truncatewords', 'one two three four', [0]))->toBe('one...');
});

test('strip html', function () {
    expect($this->filters->invoke($this->context, 'strip_html', '<div>test</div>'))->toBe('test');
    expect($this->filters->invoke($this->context, 'strip_html', "<div id='test'>test</div>"))->toBe('test');
    expect($this->filters->invoke($this->context, 'strip_html', "<script type='text/javascript'>document.write('some stuff');</script>"))->toBe('');
    expect($this->filters->invoke($this->context, 'strip_html', "<style type='text/css'>foo bar</style>"))->toBe('');
    expect($this->filters->invoke($this->context, 'strip_html', "<div\nclass='multiline'>test</div>"))->toBe('test');
    expect($this->filters->invoke($this->context, 'strip_html', "<!-- foo bar \n test -->test"))->toBe('test');
    expect($this->filters->invoke($this->context, 'strip_html', null))->toBe('');
    expect($this->filters->invoke($this->context, 'strip_html', '<<<script </script>script>foo;</script>'))->toBe('foo;');
});

test('join', function () {
    expect($this->filters->invoke($this->context, 'join', [1, 2, 3, 4]))->toBe('1 2 3 4');
    expect($this->filters->invoke($this->context, 'join', [1, 2, 3, 4], [' - ']))->toBe('1 - 2 - 3 - 4');
    expect($this->filters->invoke($this->context, 'join', [1, 2, 3, 4], [1]))->toBe('1121314');
});

test('sort', function () {
    expect($this->filters->invoke($this->context, 'sort', [4, 3, 2, 1]))->toBe([1, 2, 3, 4]);
    expect($this->filters->invoke($this->context, 'sort', [['a' => 4], ['a' => 3], ['a' => 1], ['a' => 2]], ['a']))->toBe([['a' => 1], ['a' => 2], ['a' => 3], ['a' => 4]]);
    expect($this->filters->invoke($this->context, 'sort', [null, 4, 3, 2, 1]))->toBe([1, 2, 3, 4, null]);
    expect($this->filters->invoke($this->context, 'sort', [['a' => 4], ['a' => 3], [], ['a' => 1], ['a' => 2]], ['a']))->toBe([['a' => 1], ['a' => 2], ['a' => 3], ['a' => 4]]);
});

test('sort when property is sometimes missing puts nulls last', function () {
    expect($this->filters->invoke($this->context, 'sort', [
        ['price' => 4, 'handle' => 'alpha'],
        ['handle' => 'beta'],
        ['price' => 1, 'handle' => 'gamma'],
        ['handle' => 'delta'],
        ['price' => 2, 'handle' => 'epsilon'],
    ], ['price']))->toBe([
        ['price' => 1, 'handle' => 'gamma'],
        ['price' => 2, 'handle' => 'epsilon'],
        ['price' => 4, 'handle' => 'alpha'],
        ['handle' => 'beta'],
        ['handle' => 'delta'],
    ]);
});

test('sort natural', function () {
    expect($this->filters->invoke($this->context, 'sort_natural', ['c', 'D', 'a', 'B']))->toBe(['a', 'B', 'c', 'D']);
    expect($this->filters->invoke($this->context, 'sort_natural', [['a' => 'D'], ['a' => 'c'], ['a' => 'a'], ['a' => 'B']], ['a']))->toBe([['a' => 'a'], ['a' => 'B'], ['a' => 'c'], ['a' => 'D']]);
    expect($this->filters->invoke($this->context, 'sort_natural', [null, 'c', 'D', 'a', 'B']))->toBe(['a', 'B', 'c', 'D', null]);
    expect($this->filters->invoke($this->context, 'sort_natural', [['a' => 'D'], ['a' => 'c'], [], ['a' => 'a'], ['a' => 'B']], ['a']))->toBe([['a' => 'a'], ['a' => 'B'], ['a' => 'c'], ['a' => 'D']]);
});

test('sort natural when property is sometimes missing puts nulls last', function () {
    expect($this->filters->invoke($this->context, 'sort_natural', [
        ['price' => '4', 'handle' => 'alpha'],
        ['handle' => 'beta'],
        ['price' => '1', 'handle' => 'gamma'],
        ['handle' => 'delta'],
        ['price' => 2, 'handle' => 'epsilon'],
    ], ['price']))->toBe([
        ['price' => '1', 'handle' => 'gamma'],
        ['price' => 2, 'handle' => 'epsilon'],
        ['price' => '4', 'handle' => 'alpha'],
        ['handle' => 'beta'],
        ['handle' => 'delta'],
    ]);
});

test('sort natural case check', function () {
    expect($this->filters->invoke($this->context, 'sort_natural', [
        ['key' => 'X'],
        ['key' => 'Y'],
        ['key' => 'Z'],
        ['fake' => 't'],
        ['key' => 'a'],
        ['key' => 'b'],
        ['key' => 'c'],
    ], ['key']))->toBe([
        ['key' => 'a'],
        ['key' => 'b'],
        ['key' => 'c'],
        ['key' => 'X'],
        ['key' => 'Y'],
        ['key' => 'Z'],
        ['fake' => 't'],
    ]);
    expect($this->filters->invoke($this->context, 'sort_natural', ['X', 'Y', 'Z', 'a', 'b', 'c']))->toBe(['a', 'b', 'c', 'X', 'Y', 'Z']);
});

test('sort empty array', function () {
    expect($this->filters->invoke($this->context, 'sort', [], ['a']))->toBe([]);
    expect($this->filters->invoke($this->context, 'sort_natural', [], ['a']))->toBe([]);
});

test('numerical vs lexicographical sort', function () {
    expect($this->filters->invoke($this->context, 'sort', [10, 2]))->toBe([2, 10]);
    expect($this->filters->invoke($this->context, 'sort', [['a' => 10], ['a' => 2]], ['a']))->toBe([['a' => 2], ['a' => 10]]);
    expect($this->filters->invoke($this->context, 'sort', ['10', '2']))->toBe(['10', '2']);
    expect($this->filters->invoke($this->context, 'sort', [['a' => '10'], ['a' => '2']], ['a']))->toBe([['a' => '10'], ['a' => '2']]);
});

test('uniq', function () {
    expect($this->filters->invoke($this->context, 'uniq', ['foo']))->toBe(['foo']);
    expect($this->filters->invoke($this->context, 'uniq', [1, 1, 3, 2, 3, 1, 4, 3, 2, 1]))->toBe([1, 3, 2, 4]);
    expect($this->filters->invoke($this->context, 'uniq', [['a' => 1], ['a' => 3], ['a' => 1], ['a' => 2]], ['a']))->toBe([['a' => 1], ['a' => 3], ['a' => 2]]);
    expect($this->filters->invoke($this->context, 'uniq', [], ['a']))->toBe([]);

    $testDrop = new TestDrop('test');
    $testDropAlternate = new TestDrop('test');
    expect($this->filters->invoke($this->context, 'uniq', [$testDrop, $testDropAlternate], ['value']))->toBe([$testDrop]);
});

test('compact', function () {
    expect($this->filters->invoke($this->context, 'compact', []))->toBe([]);
    expect($this->filters->invoke($this->context, 'compact', [1, null, 2, 3]))->toBe([1, 2, 3]);
    expect($this->filters->invoke($this->context, 'compact', [['a' => 1], ['a' => 3], [], ['a' => 2]], ['a']))->toBe([['a' => 1], ['a' => 3], ['a' => 2]]);
});

test('reverse', function () {
    expect($this->filters->invoke($this->context, 'reverse', [1, 2, 3, 4]))->toBe([4, 3, 2, 1]);
});

test('map returns empty on 2d input array', function () {
    $foo = [
        [1],
        [2],
        [3],
    ];

    expect(fn () => $this->filters->invoke($this->context, 'map', $foo, ['bar']))->toThrow(InvalidArgumentException::class);
});

test('map returns empty with no property', function () {
    $foo = [
        [1],
        [2],
        [3],
    ];

    expect(fn () => $this->filters->invoke($this->context, 'map', $foo, [null]))->toThrow(InvalidArgumentException::class);
});

test('date', function () {
    expect($this->filters->invoke($this->context, 'date', new DateTime('2006-05-05 10:00:00'), ['%B']))->toBe('May');
    expect($this->filters->invoke($this->context, 'date', new DateTime('2006-06-05 10:00:00'), ['%B']))->toBe('June');
    expect($this->filters->invoke($this->context, 'date', new DateTime('2006-07-05 10:00:00'), ['%B']))->toBe('July');

    expect($this->filters->invoke($this->context, 'date', '2006-05-05 10:00:00', ['%B']))->toBe('May');
    expect($this->filters->invoke($this->context, 'date', '2006-06-05 10:00:00', ['%B']))->toBe('June');
    expect($this->filters->invoke($this->context, 'date', '2006-07-05 10:00:00', ['%B']))->toBe('July');

    expect($this->filters->invoke($this->context, 'date', '2006-07-05 10:00:00', ['']))->toBe('2006-07-05 10:00:00');
    expect($this->filters->invoke($this->context, 'date', '2006-07-05 10:00:00', [null]))->toBe('2006-07-05 10:00:00');

    expect($this->filters->invoke($this->context, 'date', '2006-07-05 10:00:00', ['%m/%d/%Y']))->toBe('07/05/2006');

    expect($this->filters->invoke($this->context, 'date', 'Fri Jul 16 01:00:00 2004', ['%m/%d/%Y']))->toBe('07/16/2004');
    expect($this->filters->invoke($this->context, 'date', 'now', ['%Y']))->toBe(date('Y'));
    expect($this->filters->invoke($this->context, 'date', 'today', ['%Y']))->toBe(date('Y'));

    expect($this->filters->invoke($this->context, 'date', null, ['%B']))->toBeNull();
    expect($this->filters->invoke($this->context, 'date', '', ['%B']))->toBe('');

    expect($this->filters->invoke($this->context, 'date', 1152098955, ['%m/%d/%Y']))->toBe('07/05/2006');
    expect($this->filters->invoke($this->context, 'date', '1152098955', ['%m/%d/%Y']))->toBe('07/05/2006');
});

test('date preserves literal text and escaped percent signs', function (string $format, string $expected) {
    expect($this->filters->invoke($this->context, 'date', '2024-03-05 14:07:09 UTC', [$format]))
        ->toBe($expected);
})->with([
    ['Day %d at %H', 'Day 05 at 14'],
    ['Today is %A', 'Today is Tuesday'],
    ['Y-m-d', 'Y-m-d'],
    ['%%Y', '%Y'],
    ['%q %Q', '%q %Q'],
]);

test('date supports strftime directives and flags', function (string $format, string $expected) {
    expect($this->filters->invoke($this->context, 'date', '2024-03-05 14:07:09.123456 UTC', [$format]))
        ->toBe($expected);
})->with([
    ['%j %U %W %e %k %l', '065 09 10  5 14  2'],
    ['%-d/%-m', '5/3'],
    ['%^a %^B', 'TUE MARCH'],
    ['%c', 'Tue Mar  5 14:07:09 2024'],
    ['%L %N', '123 123456000'],
    ['%C %G %V %g', '20 2024 10 24'],
    ['%D %F %v %r %R %T %x %X', '03/05/24 2024-03-05  5-MAR-2024 02:07:09 PM 14:07 14:07:09 03/05/24 14:07:09'],
    ['%_d %0e %-e', ' 5 05 5'],
    ['%^c', 'TUE MAR  5 14:07:09 2024'],
    ['%a %A %b %B %h %u %w %p %P', 'Tue Tuesday Mar March Mar 2 2 PM pm'],
    ['%H %I %M %S %m %y %Y', '14 02 07 09 03 24 2024'],
    ['%n%t%%', "\n\t%"],
    ['%s', '1709647629'],
    ['%#a %Ec %::z %:d %5:d %', '%#a %Ec %::z %:d %5:d %'],
]);

test('date supports widths like Ruby', function (string $format, string $expected) {
    expect($this->filters->invoke($this->context, 'date', '2024-03-05 14:07:09.123456 UTC', [$format]))
        ->toBe($expected);
})->with([
    ['%3N', '123'],
    ['%6N', '123456'],
    ['%12N', '123456000000'],
    ['%2L', '12'],
    ['%Y-%m-%dT%H:%M:%S.%3N%:z', '2024-03-05T14:07:09.123+00:00'],
    ['%5d', '00005'],
    ['%_5d', '    5'],
    ['%05e', '00005'],
    ['%10Y', '0000002024'],
    ['%010s', '1709647629'],
    ['%12s', '001709647629'],
    ['%6b', '   Mar'],
    ['%06b', '000Mar'],
    ['%^6b', '   MAR'],
    ['%-6b', 'Mar'],
    ['%-06d', '5'],
    ['%12F', '  2024-03-05'],
    ['%5%', '    %'],
    ['%6z', '+00000'],
    ['%8:z', '+0000:00'],
    ['%8Z', '     UTC'],
    ['%1Y', '2024'],
    ['%_06d', '000005'],
]);

test('date leaves widths above 999 as literal text', function () {
    expect($this->filters->invoke($this->context, 'date', '2024-03-05', ['%1000d']))->toBe('%1000d');
});

test('date preserves unparseable values without warnings or coercion', function (mixed $input) {
    set_error_handler(function (int $severity, string $message): never {
        throw new ErrorException($message, 0, $severity);
    });

    try {
        expect($this->filters->invoke($this->context, 'date', $input, ['%Y']))->toBe($input);
    } finally {
        restore_error_handler();
    }
})->with(['garbage', '2024-13-45', '3.7', '-1', '999999999999999999999999999999', "invalid\0date", '', null, 3.7, true, false]);

test('date handles week boundaries and leap years', function (string $input, string $expected) {
    expect($this->filters->invoke($this->context, 'date', $input, ['%j %U %W %G %V %g']))->toBe($expected);
})->with([
    ['2021-01-01 UTC', '001 00 00 2020 53 20'],
    ['2023-01-01 UTC', '001 01 00 2022 52 22'],
    ['2024-01-01 UTC', '001 00 01 2024 01 24'],
    ['2020-02-29 UTC', '060 08 08 2020 09 20'],
    ['2024-12-31 UTC', '366 52 53 2025 01 25'],
]);

test('date preserves timezone offsets', function (string $input, string $expected) {
    expect($this->filters->invoke($this->context, 'date', $input, ['%z %:z %Z']))->toBe($expected);
})->with([
    ['2024-03-05 14:07:09 UTC', '+0000 +00:00 UTC'],
    ['2024-03-05T14:07:09Z', '+0000 +00:00 UTC'],
    ['2024-03-05 14:07:09 +0530', '+0530 +05:30 '],
    ['2024-03-05 14:07:09 -0330', '-0330 -03:30 '],
]);

test('date formats timestamps in the default timezone', function () {
    $timezone = date_default_timezone_get();
    date_default_timezone_set('America/New_York');

    try {
        foreach ([0, '0', -1] as $input) {
            expect($this->filters->invoke($this->context, 'date', $input, ['%F %T %z']))
                ->toBe($input === -1 ? '1969-12-31 18:59:59 -0500' : '1969-12-31 19:00:00 -0500');
        }
    } finally {
        date_default_timezone_set($timezone);
    }
});

test('first last', function () {
    expect($this->filters->invoke($this->context, 'first', [1, 2, 3]))->toBe(1);
    expect($this->filters->invoke($this->context, 'last', [1, 2, 3]))->toBe(3);
    expect($this->filters->invoke($this->context, 'first', 'Hello World'))->toBe('H');
    expect($this->filters->invoke($this->context, 'last', 'Hello World'))->toBe('d');
    expect($this->filters->invoke($this->context, 'first', 'éclair'))->toBe('é');
    expect($this->filters->invoke($this->context, 'last', 'éclair'))->toBe('r');

    expect($this->filters->invoke($this->context, 'first', []))->toBeNull();
    expect($this->filters->invoke($this->context, 'last', []))->toBeNull();
    expect($this->filters->invoke($this->context, 'first', ['a' => 1, 'b' => 2]))->toBe(['a', 1]);
    expect($this->filters->invoke($this->context, 'last', ['a' => 1, 'b' => 2]))->toBeNull();
});

test('concat', function () {
    expect($this->filters->invoke($this->context, 'concat', [1, 2], [[3, 4]]))->toBe([1, 2, 3, 4]);
    expect($this->filters->invoke($this->context, 'concat', [1, 2], [['a']]))->toBe([1, 2, 'a']);
    expect($this->filters->invoke($this->context, 'concat', [1, 2], [[10]]))->toBe([1, 2, 10]);

    expect(fn () => $this->filters->invoke($this->context, 'concat', [1, 2], [10]))->toThrow(InvalidArgumentException::class);
});

test('where string keys', function () {
    $input = ['alpha', 'beta', 'gamma', 'delta'];

    $expectation = ['beta'];

    expect($this->filters->invoke($this->context, 'where', $input, ['be']))->toBe($expectation);
});

test('where no key set', function () {
    $input = [
        ['handle' => 'alpha', 'ok' => true],
        ['handle' => 'beta'],
        ['handle' => 'gamma'],
        ['handle' => 'delta', 'ok' => true],
    ];

    $expectation = [
        ['handle' => 'alpha', 'ok' => true],
        ['handle' => 'delta', 'ok' => true],
    ];

    expect($this->filters->invoke($this->context, 'where', $input, ['ok', true]))->toBe($expectation);
    expect($this->filters->invoke($this->context, 'where', $input, ['ok']))->toBe($expectation);
});

test('where non boolean value', function () {
    $input = [
        ['message' => 'Bonjour!', 'language' => 'French'],
        ['message' => 'Hello!', 'language' => 'English'],
        ['message' => 'Hallo!', 'language' => 'German'],
    ];

    expect($this->filters->invoke($this->context, 'where', $input, ['language', 'French']))->toBe([['message' => 'Bonjour!', 'language' => 'French']]);
    expect($this->filters->invoke($this->context, 'where', $input, ['language', 'German']))->toBe([['message' => 'Hallo!', 'language' => 'German']]);
    expect($this->filters->invoke($this->context, 'where', $input, ['language', 'English']))->toBe([['message' => 'Hello!', 'language' => 'English']]);
});

test('where non array map input', function () {
    expect($this->filters->invoke($this->context, 'where', ['a' => 'ok'], ['a', 'ok']))->toBe([['a' => 'ok']]);
    expect($this->filters->invoke($this->context, 'where', ['a' => 'not ok'], ['a', 'ok']))->toBe([]);
});

test('where indexable but non map value', function () {
    expect(fn () => $this->filters->invoke($this->context, 'where', 1, ['ok', true]))->toThrow(InvalidArgumentException::class);
    expect(fn () => $this->filters->invoke($this->context, 'where', 1, ['ok']))->toThrow(InvalidArgumentException::class);
});

test('where array of only unindexable values', function () {
    expect($this->filters->invoke($this->context, 'where', [null], ['ok', true]))->toBeNull();
    expect($this->filters->invoke($this->context, 'where', [null], ['ok']))->toBeNull();
});

test('where no target value', function () {
    $input = [
        ['foo' => false],
        ['foo' => true],
        ['foo' => 'for sure'],
        ['bar' => true],
    ];

    expect($this->filters->invoke($this->context, 'where', $input, ['foo']))->toBe([['foo' => true], ['foo' => 'for sure']]);
});

test('sum with all numbers', function () {
    $input = [1, 2];

    expect($this->filters->invoke($this->context, 'sum', $input))->toBe(3);
    expect(fn () => $this->filters->invoke($this->context, 'sum', $input, ['quantity']))->toThrow(InvalidArgumentException::class);
});

test('sum with numeric strings', function () {
    $input = [1, 2, '3', '4'];

    expect($this->filters->invoke($this->context, 'sum', $input))->toBe(10);
    expect(fn () => $this->filters->invoke($this->context, 'sum', $input, ['quantity']))->toThrow(InvalidArgumentException::class);
});

test('sum with indexable map values', function () {
    $input = [
        ['quantity' => 1],
        ['quantity' => 2, 'weight' => 3],
        ['weight' => 4],
    ];

    expect($this->filters->invoke($this->context, 'sum', $input))->toBe(0);
    expect($this->filters->invoke($this->context, 'sum', $input, ['quantity']))->toBe(3);
    expect($this->filters->invoke($this->context, 'sum', $input, ['weight']))->toBe(7);
    expect($this->filters->invoke($this->context, 'sum', $input, ['subtotal']))->toBe(0);
});

test('sum with indexable non map values', function () {
    $input = [1, 2, 'foo', ['quantity' => 3]];

    expect($this->filters->invoke($this->context, 'sum', $input))->toBe(3);
});

test('sum with unindexable values', function () {
    $input = [1, true, null, ['quantity' => 2]];

    expect($this->filters->invoke($this->context, 'sum', $input))->toBe(1);
});

test('join calls to liquid on each element', function () {
    $drop = new class implements \Keepsuit\Liquid\Contracts\MapsToLiquid
    {
        public function toLiquid(): string
        {
            return 'i did it';
        }
    };

    expect($this->filters->invoke($this->context, 'join', [$drop, $drop], [', ']))->toBe('i did it, i did it');
});

describe('rendering with template backends', function () {
    test('map', function (bool $compiled) {
        expect($this->filters->invoke($this->context, 'map', [['a' => 1], ['a' => 2], ['a' => 3], ['a' => 4]], ['a']))->toBe([1, 2, 3, 4]);

        assertTemplateResult(
            'abc',
            "{{ ary | map:'foo' | map:'bar' }}",
            ['ary' => [['foo' => ['bar' => 'a']], ['foo' => ['bar' => 'b']], ['foo' => ['bar' => 'c']]]],
            compiled: $compiled);
    });

    test('map calls toLiquid', function (bool $compiled) {
        $thing = new ThingWithParamToLiquid;

        assertTemplateResult(
            'woot: 1',
            '{{ foo | map: "whatever" }}',
            ['foo' => [$thing]], compiled: $compiled);
    });

    test('map calls context', function (bool $compiled) {
        $model = new \Keepsuit\Liquid\Tests\Stubs\TestModel('test');

        assertTemplateResult(
            '{test=>1234}',
            '{{ foo | map: "registers" }}',
            staticData: [
                'foo' => $model,
            ],
            registers: [
                'test' => 1234,
            ], compiled: $compiled);
    });

    test('map on hashes', function (bool $compiled) {
        assertTemplateResult(
            '4217',
            '{{ thing | map: "foo" | map: "bar" }}',
            staticData: ['thing' => ['foo' => [['bar' => 42], ['bar' => 17]]]], compiled: $compiled);
    });

    test('legacy map on hashes with dynamic key', function (bool $compiled) {
        assertTemplateResult(
            '42',
            '{% assign key = \'foo\' %}{{ thing | map: key | map: \'bar\' }}',
            staticData: ['thing' => ['foo' => ['bar' => 42]]], compiled: $compiled);
    });

    test('sort calls to liquid', function (bool $compiled) {
        $t = new ThingWithParamToLiquid;

        assertTemplateResult(
            'woot: 1',
            '{{ foo | sort: "whatever" }}',
            staticData: ['foo' => [$t]], compiled: $compiled);

        expect($t->value)->toBe(1);
    });

    test('map over Closure', function (bool $compiled) {
        $d = new TestDrop('testfoo');
        $c = fn () => $d;

        assertTemplateResult(
            'testfoo',
            '{{ closures | map: "value" }}',
            staticData: ['closures' => [$c]], compiled: $compiled);
    });

    test('map over drops returning Closures', function (bool $compiled) {
        $drops = [
            ['closure' => fn () => 'foo'],
            ['closure' => fn () => 'bar'],
        ];

        assertTemplateResult(
            'foobar',
            '{{ drops | map: "closure" }}',
            staticData: ['drops' => $drops], compiled: $compiled);
    });

    test('map works on iterator', function (bool $compiled) {
        assertTemplateResult(
            '123',
            '{{ foo | map: "foo" }}',
            staticData: ['foo' => new \Keepsuit\Liquid\Tests\Stubs\IteratorDrop], compiled: $compiled);
    });

    test('sort works on iterator', function (bool $compiled) {
        assertTemplateResult(
            '213',
            '{{ foo | sort: "bar" | map: "foo" }}',
            staticData: ['foo' => new \Keepsuit\Liquid\Tests\Stubs\IteratorDrop], compiled: $compiled);
    });

    test('first and last calls toLiquid', function (bool $compiled) {
        assertTemplateResult(
            'foobar',
            '{{ foo | first }}',
            staticData: ['foo' => [new \Keepsuit\Liquid\Tests\Stubs\ThingWithToLiquid]], compiled: $compiled);
        assertTemplateResult(
            'foobar',
            '{{ foo | last }}',
            staticData: ['foo' => [new \Keepsuit\Liquid\Tests\Stubs\ThingWithToLiquid]], compiled: $compiled);
    });

    test('truncate calls toLiquid', function (bool $compiled) {
        assertTemplateResult(
            'wo...',
            '{{ foo | truncate: 5 }}',
            staticData: ['foo' => new ThingWithParamToLiquid], compiled: $compiled);
    });

    test('replace', function (bool $compiled) {
        expect($this->filters->invoke($this->context, 'replace', 'a a a a', ['a', 'b']))->toBe('b b b b');
        expect($this->filters->invoke($this->context, 'replace', '1 1 1 1', [1, 2]))->toBe('2 2 2 2');
        expect($this->filters->invoke($this->context, 'replace', '1 1 1 1', [2, 3]))->toBe('1 1 1 1');
        assertTemplateResult(
            '2 2 2 2',
            "{{ '1 1 1 1' | replace: '1', 2 }}",
            compiled: $compiled);

        expect($this->filters->invoke($this->context, 'replace_first', 'a a a a', ['a', 'b']))->toBe('b a a a');
        expect($this->filters->invoke($this->context, 'replace_first', '1 1 1 1', [1, 2]))->toBe('2 1 1 1');
        expect($this->filters->invoke($this->context, 'replace_first', '1 1 1 1', [2, 3]))->toBe('1 1 1 1');
        assertTemplateResult(
            '2 1 1 1',
            "{{ '1 1 1 1' | replace_first: '1', 2 }}",
            compiled: $compiled);

        expect($this->filters->invoke($this->context, 'replace_last', 'a a a a', ['a', 'b']))->toBe('a a a b');
        expect($this->filters->invoke($this->context, 'replace_last', '1 1 1 1', [1, 2]))->toBe('1 1 1 2');
        expect($this->filters->invoke($this->context, 'replace_last', '1 1 1 1', [2, 3]))->toBe('1 1 1 1');
        assertTemplateResult(
            '1 1 1 2',
            "{{ '1 1 1 1' | replace_last: '1', 2 }}",
            compiled: $compiled);
    });

    test('remove', function (bool $compiled) {
        expect($this->filters->invoke($this->context, 'remove', 'a a a a', ['a']))->toBe('   ');
        assertTemplateResult(
            '   ',
            "{{ '1 1 1 1' | remove: 1 }}",
            compiled: $compiled);

        expect($this->filters->invoke($this->context, 'remove_first', 'a b a a', ['a ']))->toBe('b a a');
        assertTemplateResult(
            ' 1 1 1',
            "{{ '1 1 1 1' | remove_first: 1 }}",
            compiled: $compiled);

        expect($this->filters->invoke($this->context, 'remove_last', 'a a b a', [' a']))->toBe('a a b');
        assertTemplateResult(
            '1 1 1 ',
            "{{ '1 1 1 1' | remove_last: 1 }}",
            compiled: $compiled);
    });

    test('pipes in string arguments', function (bool $compiled) {
        assertTemplateResult('foobar', "{{ 'foo|bar' | remove: '|' }}", compiled: $compiled);
    });

    test('strip', function (bool $compiled) {
        assertTemplateResult('ab c', '{{ source | strip }}', staticData: ['source' => ' ab c  '], compiled: $compiled);
        assertTemplateResult('ab c', '{{ source | strip }}', staticData: ['source' => " \tab c  \n \t"], compiled: $compiled);
    });

    test('lstrip', function (bool $compiled) {
        assertTemplateResult('ab c  ', '{{ source | lstrip }}', staticData: ['source' => ' ab c  '], compiled: $compiled);
        assertTemplateResult("ab c  \n \t", '{{ source | lstrip }}', staticData: ['source' => " \tab c  \n \t"], compiled: $compiled);
    });

    test('rstrip', function (bool $compiled) {
        assertTemplateResult(' ab c', '{{ source | rstrip }}', staticData: ['source' => ' ab c  '], compiled: $compiled);
        assertTemplateResult(" \tab c", '{{ source | rstrip }}', staticData: ['source' => " \tab c  \n \t"], compiled: $compiled);
    });

    test('squish', function (bool $compiled) {
        assertTemplateResult('foo bar boo', '{{ source | squish }}', staticData: ['source' => " foo   bar\n\t   boo   "], compiled: $compiled);
        assertTemplateResult('', '{{ source | squish }}', staticData: ['source' => null], compiled: $compiled);
        assertTemplateResult('', '{{ source | squish }}', staticData: ['source' => ' '], compiled: $compiled);
    });

    test('strip new lines', function (bool $compiled) {
        assertTemplateResult('abc', '{{ source | strip_newlines }}', staticData: ['source' => "a\nb\nc"], compiled: $compiled);
        assertTemplateResult('abc', '{{ source | strip_newlines }}', staticData: ['source' => "a\r\nb\nc"], compiled: $compiled);
    });

    test('new lines to br', function (bool $compiled) {
        assertTemplateResult("a<br />\nb<br />\nc", '{{ source | newline_to_br }}', staticData: ['source' => "a\nb\nc"], compiled: $compiled);
        assertTemplateResult("a<br />\nb<br />\nc", '{{ source | newline_to_br }}', staticData: ['source' => "a\r\nb\nc"], compiled: $compiled);
    });

    test('plus', function (bool $compiled) {
        assertTemplateResult('2', '{{ 1 | plus:1 }}', compiled: $compiled);
        assertTemplateResult('2.1', "{{ '1' | plus:'1.1' }}", compiled: $compiled);

        assertTemplateResult('5', "{{ price | plus:'2' }}", staticData: ['price' => new NumberDrop(3)], compiled: $compiled);
    });

    test('minus', function (bool $compiled) {
        assertTemplateResult('4', '{{ 5 | minus:1 }}', compiled: $compiled);
        assertTemplateResult('2.3', "{{ '4.3' | minus:'2' }}", compiled: $compiled);

        assertTemplateResult('5', "{{ price | minus:'2' }}", staticData: ['price' => new NumberDrop(7)], compiled: $compiled);
    });

    test('abs', function (bool $compiled) {
        assertTemplateResult('17', '{{ 17 | abs }}', compiled: $compiled);
        assertTemplateResult('17', '{{ -17 | abs }}', compiled: $compiled);
        assertTemplateResult('17', "{{ '17' | abs }}", compiled: $compiled);
        assertTemplateResult('17', "{{ '-17' | abs }}", compiled: $compiled);
        assertTemplateResult('0', '{{ 0 | abs }}', compiled: $compiled);
        assertTemplateResult('0', "{{ '0' | abs }}", compiled: $compiled);
        assertTemplateResult('17.42', '{{ 17.42 | abs }}', compiled: $compiled);
        assertTemplateResult('17.42', '{{ -17.42 | abs }}', compiled: $compiled);
        assertTemplateResult('17.42', "{{ '17.42' | abs }}", compiled: $compiled);
        assertTemplateResult('17.42', "{{ '-17.42' | abs }}", compiled: $compiled);
    });

    test('times', function (bool $compiled) {
        assertTemplateResult('12', '{{ 3 | times:4 }}', compiled: $compiled);
        assertTemplateResult('7.25', '{{ 0.0725 | times:100 }}', compiled: $compiled);
        assertTemplateResult('-7.25', '{{ "-0.0725" | times:100 }}', compiled: $compiled);
        assertTemplateResult('7.25', '{{ "-0.0725" | times: -100 }}', compiled: $compiled);
        assertTemplateResult('4', '{{ price | times:2 }}', ['price' => new NumberDrop(2)], compiled: $compiled);
    });

    test('divided by', function (bool $compiled) {
        assertTemplateResult('4', '{{ 12 | divided_by:3 }}', compiled: $compiled);
        assertTemplateResult('4', '{{ 14 | divided_by:3 }}', compiled: $compiled);

        assertTemplateResult('5', '{{ 15 | divided_by:3 }}', compiled: $compiled);
        expect(fn () => renderTemplate('{{ 5 | divided_by:0 }}', compiled: $compiled))->toThrow(ArithmeticException::class);

        assertTemplateResult('0.5', '{{ 2.0 | divided_by:4 }}', compiled: $compiled);
        assertTemplateResult('5', '{{ price | divided_by:2 }}', ['price' => new NumberDrop(10)], compiled: $compiled);
    });

    test('modulo', function (bool $compiled) {
        assertTemplateResult('1', '{{ 3 | modulo:2 }}', compiled: $compiled);
        expect(fn () => renderTemplate('{{ 1 | modulo: 0 }}', compiled: $compiled))->toThrow(ArithmeticException::class);
        assertTemplateResult('1', '{{ price | modulo:2 }}', ['price' => new NumberDrop(3)], compiled: $compiled);
    });

    test('round', function (bool $compiled) {
        assertTemplateResult('5', '{{ input | round }}', ['input' => 4.6], compiled: $compiled);
        assertTemplateResult('4', "{{ '4.3' | round }}", compiled: $compiled);
        assertTemplateResult('4.56', '{{ input | round: 2 }}', ['input' => 4.5612], compiled: $compiled);
        assertTemplateResult('5', '{{ price | round }}', ['price' => new NumberDrop(4.6)], compiled: $compiled);
        assertTemplateResult('4', '{{ price | round }}', ['price' => new NumberDrop(4.3)], compiled: $compiled);
    });

    test('ceil', function (bool $compiled) {
        assertTemplateResult('5', '{{ input | ceil }}', ['input' => 4.6], compiled: $compiled);
        assertTemplateResult('5', "{{ '4.3' | ceil }}", compiled: $compiled);
        assertTemplateResult('5', '{{ price | ceil }}', ['price' => new NumberDrop(4.6)], compiled: $compiled);
    });

    test('floor', function (bool $compiled) {
        assertTemplateResult('4', '{{ input | floor }}', ['input' => 4.6], compiled: $compiled);
        assertTemplateResult('4', "{{ '4.3' | floor }}", compiled: $compiled);
        assertTemplateResult('4', '{{ price | floor }}', ['price' => new NumberDrop(4.6)], compiled: $compiled);
    });

    test('at most', function (bool $compiled) {
        assertTemplateResult('4', '{{ 5 | at_most:4 }}', compiled: $compiled);
        assertTemplateResult('5', '{{ 5 | at_most:5 }}', compiled: $compiled);
        assertTemplateResult('5', '{{ 5 | at_most:6 }}', compiled: $compiled);

        assertTemplateResult('4.5', '{{ 4.5 | at_most:5 }}', compiled: $compiled);
        assertTemplateResult('5', '{{ width | at_most:5 }}', ['width' => new NumberDrop(6)], compiled: $compiled);
        assertTemplateResult('4', '{{ width | at_most:5 }}', ['width' => new NumberDrop(4)], compiled: $compiled);
        assertTemplateResult('4', '{{ 5 | at_most:width }}', ['width' => new NumberDrop(4)], compiled: $compiled);
    });

    test('at least', function (bool $compiled) {
        assertTemplateResult('5', '{{ 5 | at_least:4 }}', compiled: $compiled);
        assertTemplateResult('5', '{{ 5 | at_least:5 }}', compiled: $compiled);
        assertTemplateResult('6', '{{ 5 | at_least:6 }}', compiled: $compiled);

        assertTemplateResult('5', '{{ 4.5 | at_least:5 }}', compiled: $compiled);
        assertTemplateResult('6', '{{ width | at_least:5 }}', ['width' => new NumberDrop(6)], compiled: $compiled);
        assertTemplateResult('5', '{{ width | at_least:5 }}', ['width' => new NumberDrop(4)], compiled: $compiled);
        assertTemplateResult('6', '{{ 5 | at_least:width }}', ['width' => new NumberDrop(6)], compiled: $compiled);
    });

    test('append', function (bool $compiled) {
        assertTemplateResult('bcd', "{{ a | append: 'd'}}", ['a' => 'bc', 'b' => 'd'], compiled: $compiled);
        assertTemplateResult('bcd', '{{ a | append: b}}', ['a' => 'bc', 'b' => 'd'], compiled: $compiled);
    });

    test('prepend', function (bool $compiled) {
        assertTemplateResult('abc', "{{ a | prepend: 'a'}}", ['a' => 'bc', 'b' => 'a'], compiled: $compiled);
        assertTemplateResult('abc', '{{ a | prepend: b}}', ['a' => 'bc', 'b' => 'a'], compiled: $compiled);
    });

    test('default', function (bool $compiled) {
        expect($this->filters->invoke($this->context, 'default', 'foo', ['bar']))->toBe('foo');
        expect($this->filters->invoke($this->context, 'default', null, ['bar']))->toBe('bar');
        expect($this->filters->invoke($this->context, 'default', '', ['bar']))->toBe('bar');
        expect($this->filters->invoke($this->context, 'default', false, ['bar']))->toBe('bar');
        expect($this->filters->invoke($this->context, 'default', [], ['bar']))->toBe('bar');

        assertTemplateResult('bar', "{{ false | default: 'bar' }}", compiled: $compiled);
        assertTemplateResult('bar', "{{ drop | default: 'bar' }}", ['drop' => new BooleanDrop(false)], compiled: $compiled);
        assertTemplateResult('Yay', "{{ drop | default: 'bar' }}", ['drop' => new BooleanDrop(true)], compiled: $compiled);
    });

    test('default handle undefined variable', function (bool $compiled, bool $strict) {
        expect($this->filters->invoke($this->context, 'default', new UndefinedVariable('foo'), ['bar']))->toBe('bar');

        assertTemplateResult('bar', '{{ foo | default: "bar" }}', strictVariables: $strict, compiled: $compiled);
        assertTemplateResult('bar', '{{ foo.x | default: "bar" }}', strictVariables: $strict, compiled: $compiled);
        assertTemplateResult('bar', '{{ foo.x.y | default: "bar" }}', strictVariables: $strict, compiled: $compiled);
    })->with([
        'default' => false,
        'strict' => true,
    ]);

    test('default handle false', function (bool $compiled) {
        expect($this->filters->invoke($this->context, 'default', 'foo', ['bar', 'allow_false' => true]))->toBe('foo');
        expect($this->filters->invoke($this->context, 'default', null, ['bar', 'allow_false' => true]))->toBe('bar');
        expect($this->filters->invoke($this->context, 'default', '', ['bar', 'allow_false' => true]))->toBe('bar');
        expect($this->filters->invoke($this->context, 'default', false, ['bar', 'allow_false' => true]))->toBe(false);
        expect($this->filters->invoke($this->context, 'default', [], ['bar', 'allow_false' => true]))->toBe('bar');

        assertTemplateResult('false', "{{ false | default: 'bar', allow_false: true }}", compiled: $compiled);
        assertTemplateResult('Nay', "{{ drop | default: 'bar', allow_false: true }}", ['drop' => new BooleanDrop(false)], compiled: $compiled);
        assertTemplateResult('Yay', "{{ drop | default: 'bar', allow_false: true }}", ['drop' => new BooleanDrop(true)], compiled: $compiled);
    });

    test('where', function (bool $compiled) {
        $input = [
            ['handle' => 'alpha', 'ok' => true],
            ['handle' => 'beta', 'ok' => false],
            ['handle' => 'gamma', 'ok' => false],
            ['handle' => 'delta', 'ok' => true],
        ];

        $expectation = [
            ['handle' => 'alpha', 'ok' => true],
            ['handle' => 'delta', 'ok' => true],
        ];
        expect($this->filters->invoke($this->context, 'where', $input, ['ok', true]))->toBe($expectation);
        expect($this->filters->invoke($this->context, 'where', $input, ['ok']))->toBe($expectation);

        $template = "{{ array | where: 'ok' | map: 'handle' | join: ' ' }}";
        assertTemplateResult('alpha delta', $template, ['array' => $input], compiled: $compiled);
    });

    test('where with value', function (bool $compiled) {
        $input = [
            ['handle' => 'alpha', 'ok' => true],
            ['handle' => 'beta', 'ok' => false],
            ['handle' => 'gamma', 'ok' => false],
            ['handle' => 'delta', 'ok' => true],
        ];

        $template = "{{ array | where: 'ok', true | map: 'handle' | join: ' ' }}";
        assertTemplateResult('alpha delta', $template, ['array' => $input], compiled: $compiled);
    });

    test('where with false value', function (bool $compiled) {
        $input = [
            ['handle' => 'alpha', 'ok' => true],
            ['handle' => 'beta', 'ok' => false],
            ['handle' => 'gamma', 'ok' => false],
            ['handle' => 'delta', 'ok' => true],
        ];

        $template = "{{ array | where: 'ok', false | map: 'handle' | join: ' ' }}";
        assertTemplateResult('beta gamma', $template, ['array' => $input], compiled: $compiled);
    });

    test('sum without property calls to liquid', function (bool $compiled) {
        $t = new ThingWithParamToLiquid;

        renderTemplate('{{ foo | sum }}', staticData: ['foo' => [$t]], compiled: $compiled);

        expect($t->value)->toBe(1);
    });

    test('sum with property calls to liquid on property values', function (bool $compiled) {
        $t = new ThingWithParamToLiquid;

        renderTemplate('{{ foo | sum: "quantity" }}', staticData: ['foo' => [['quantity' => $t]]], compiled: $compiled);

        expect($t->value)->toBe(1);
    });

    test('find with value', function (bool $compiled) {
        $products = [
            ['title' => 'Pro goggles', 'price' => 1299],
            ['title' => 'Thermal gloves', 'price' => 1499],
            ['title' => 'Alpine jacket', 'price' => 3999],
            ['title' => 'Mountain boots', 'price' => 3899],
            ['title' => 'Safety helmet', 'price' => 1999],
        ];

        $template = <<<'LIQUID'
        {%- assign product = products | find: 'price', 3999 -%}
        {{- product.title -}}
        LIQUID;

        assertTemplateResult('Alpine jacket', $template, ['products' => $products], compiled: $compiled);
    });

    test('find on empty array', function (bool $compiled) {
        expect($this->filters->invoke($this->context, 'find', [], ['foo', 'bar']))->toBeNull();

        $template = <<<'LIQUID'
        {%- assign product = products | find: 'title.content', 'Not found' -%}
        {%- unless product -%}
        Product not found.
        {%- endunless -%}
        LIQUID;

        assertTemplateResult('Product not found.', $template, ['products' => []], compiled: $compiled);
    });

    test('find index with value', function (bool $compiled) {
        $products = [
            ['title' => 'Pro goggles', 'price' => 1299],
            ['title' => 'Thermal gloves', 'price' => 1499],
            ['title' => 'Alpine jacket', 'price' => 3999],
            ['title' => 'Mountain boots', 'price' => 3899],
            ['title' => 'Safety helmet', 'price' => 1999],
        ];

        $template = <<<'LIQUID'
        {%- assign index = products | find_index: 'price', 3999 -%}
        {{- index -}}
        LIQUID;

        assertTemplateResult('2', $template, ['products' => $products], compiled: $compiled);
    });

    test('find index on empty array', function (bool $compiled) {
        expect($this->filters->invoke($this->context, 'find_index', [], ['foo', 'bar']))->toBeNull();

        $template = <<<'LIQUID'
        {%- assign index = products | find_index: 'title.content', 'Not found' -%}
        {%- unless index -%}
        Index not found.
        {%- endunless -%}
        LIQUID;

        assertTemplateResult('Index not found.', $template, ['products' => []], compiled: $compiled);
    });

    test('has', function (bool $compiled) {
        $input = [
            ['handle' => 'alpha', 'ok' => true],
            ['handle' => 'beta', 'ok' => false],
            ['handle' => 'gamma', 'ok' => false],
            ['handle' => 'delta', 'ok' => true],
        ];

        assertTemplateResult(
            'true',
            '{{ array | has: "ok" }}',
            ['array' => $input],
            compiled: $compiled);

        assertTemplateResult(
            'true',
            '{{ array | has: "ok", true }}',
            ['array' => $input],
            compiled: $compiled);
    });

    test('has when does not have it', function (bool $compiled) {
        $input = [
            ['handle' => 'alpha', 'ok' => false],
            ['handle' => 'beta', 'ok' => false],
            ['handle' => 'gamma', 'ok' => false],
            ['handle' => 'delta', 'ok' => false],
        ];

        assertTemplateResult(
            'false',
            '{{ array | has: "ok" }}',
            ['array' => $input],
            compiled: $compiled);

        assertTemplateResult(
            'false',
            '{{ array | has: "ok", true }}',
            ['array' => $input],
            compiled: $compiled);
    });

    test('has on empty array', function (bool $compiled) {
        expect($this->filters->invoke($this->context, 'has', [], ['foo', 'bar']))->toBe(false);

        $template = <<<'LIQUID'
        {%- assign has_product = products | has: 'title.content', 'Not found' -%}
        {%- unless has_product -%}
        Product not found.
        {%- endunless -%}
        LIQUID;
        assertTemplateResult('Product not found.', $template, ['products' => []], compiled: $compiled);
    });

    test('has with false value', function (bool $compiled) {
        $input = [
            ['handle' => 'alpha', 'ok' => true],
            ['handle' => 'beta', 'ok' => false],
            ['handle' => 'gamma', 'ok' => false],
            ['handle' => 'delta', 'ok' => true],
        ];

        assertTemplateResult(
            'true',
            '{{ array | has: "ok", false }}',
            ['array' => $input],
            compiled: $compiled);
    });

    test('has with false value when does not have it', function (bool $compiled) {
        $input = [
            ['handle' => 'alpha', 'ok' => true],
            ['handle' => 'beta', 'ok' => true],
            ['handle' => 'gamma', 'ok' => true],
            ['handle' => 'delta', 'ok' => true],
        ];

        assertTemplateResult(
            'false',
            '{{ array | has: "ok", false }}',
            ['array' => $input],
            compiled: $compiled);
    });

    test('reject', function (bool $compiled) {
        $input = [
            ['handle' => 'alpha', 'ok' => true],
            ['handle' => 'beta', 'ok' => false],
            ['handle' => 'gamma', 'ok' => false],
            ['handle' => 'delta', 'ok' => true],
        ];

        assertTemplateResult(
            'beta gamma',
            '{{ array | reject: "ok" | map: "handle" | join: " " }}',
            ['array' => $input],
            compiled: $compiled);
    });

    test('reject with value', function (bool $compiled) {
        $input = [
            ['handle' => 'alpha', 'ok' => true],
            ['handle' => 'beta', 'ok' => false],
            ['handle' => 'gamma', 'ok' => false],
            ['handle' => 'delta', 'ok' => true],
        ];

        assertTemplateResult(
            'beta gamma',
            '{{ array | reject: "ok", true | map: "handle" | join: " " }}',
            ['array' => $input],
            compiled: $compiled);
    });

    test('reject with false value', function (bool $compiled) {
        $input = [
            ['handle' => 'alpha', 'ok' => true],
            ['handle' => 'beta', 'ok' => false],
            ['handle' => 'gamma', 'ok' => false],
            ['handle' => 'delta', 'ok' => true],
        ];

        assertTemplateResult(
            'alpha delta',
            '{{ array | reject: "ok", false | map: "handle" | join: " " }}',
            ['array' => $input],
            compiled: $compiled);
    });
})->with('template backends');
