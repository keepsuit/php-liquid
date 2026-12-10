<?php

use Keepsuit\Liquid\Environment;
use Keepsuit\Liquid\Exceptions\ResourceLimitException;
use Keepsuit\Liquid\Exceptions\UndefinedFilterException;
use Keepsuit\Liquid\Exceptions\UndefinedVariableException;
use Keepsuit\Liquid\Render\RenderContext;
use Keepsuit\Liquid\Render\RenderContextOptions;
use Keepsuit\Liquid\Render\ResourceLimits;
use Keepsuit\Liquid\Template;
use Keepsuit\Liquid\TemplatesCache\MemoryTemplatesCache;
use Keepsuit\Liquid\TemplateSharedState;
use Keepsuit\Liquid\Tests\Stubs\StubFileSystem;

test('template caches and partial loading accept template interface implementations', function () {
    $template = new class implements Template
    {
        private TemplateSharedState $state;

        public function __construct()
        {
            $this->state = new TemplateSharedState;
        }

        public function render(RenderContext $context): string
        {
            return '';
        }

        public function stream(RenderContext $context): Generator
        {
            yield from [];
        }

        public function getState(): TemplateSharedState
        {
            return $this->state;
        }

        public function getErrors(): array
        {
            return $this->state->errors;
        }

        public function name(): string
        {
            return 'partial';
        }
    };

    $cache = new MemoryTemplatesCache;
    $cache->set('partial', $template);

    $environment = new Environment(templatesCache: $cache);

    expect($environment->newRenderContext()->loadPartial('partial'))->toBe($template);
});

describe('rendering with template backends', function () {
    test('parsed templates implement the template contract', function (bool $compiled) {
        $template = testParseString(testEnvironmentFactory($compiled)->build(), 'hello', name: 'hello');

        expect($template)
            ->toBeInstanceOf(Template::class)
            ->and($template->getState())->toBeInstanceOf(TemplateSharedState::class)
            ->and($template->getErrors())->toBeEmpty()
            ->and($template->name())->toBe('hello');
    });

    test('assigns persist on same context between renders', function (bool $compiled) {
        $template = parseTemplate("{{ foo }}{% assign foo = 'foo' %}{{ foo }}", compiled: $compiled);

        $context = new RenderContext;
        expect($template->render($context))->toBe('foo');
        expect($template->render($context))->toBe('foofoo');
    });

    test('assigns does not persist on different contexts between renders', function (bool $compiled) {
        $template = parseTemplate("{{ foo }}{% assign foo = 'foo' %}{{ foo }}", compiled: $compiled);

        expect($template->render(new RenderContext))->toBe('foo');
        expect($template->render(new RenderContext))->toBe('foo');
    });

    test('lamdba is called once over multiple renders', function (bool $compiled) {
        $template = parseTemplate('{{ number }}', compiled: $compiled);

        $global = 0;
        $context = new RenderContext(
            staticData: [
                'number' => function () use (&$global) {
                    $global += 1;

                    return $global;
                },
            ]
        );

        expect($template->render($context))->toBe('1');
        expect($template->render($context))->toBe('1');
    });

    test('resource limits render length', function (bool $compiled) {
        $template = parseTemplate('0123456789', compiled: $compiled);

        $context = new RenderContext(
            resourceLimits: new ResourceLimits(renderLengthLimit: 9)
        );
        expect(fn () => $template->render($context))->toThrow(ResourceLimitException::class);
        expect($context->resourceLimits->reached())->toBeTrue();

        $context = new RenderContext(
            resourceLimits: new ResourceLimits(renderLengthLimit: 10)
        );
        expect($template->render($context))->toBe('0123456789');
        expect($context->resourceLimits->reached())->toBeFalse();
    });

    test('render length limit covers output from partials and custom nodes', function (bool $compiled) {
        $environment = testEnvironmentFactory($compiled)
            ->setFilesystem(new StubFileSystem(partials: ['snippet' => '{% streaming %}']))->build();
        $environment->tagRegistry->register(\Keepsuit\Liquid\Tests\Stubs\StreamingTag::class);

        // Checked once on the root output, so a node outside the library nested in
        // a partial is covered without either of them counting anything.
        $template = testParseString($environment, '{% render "snippet" %}');

        $context = $environment->newRenderContext(resourceLimits: new ResourceLimits(renderLengthLimit: 5));
        expect(fn () => $template->render($context))->toThrow(ResourceLimitException::class);

        $context = $environment->newRenderContext(resourceLimits: new ResourceLimits(renderLengthLimit: 6));
        expect($template->render($context))->toBe('abcdef');
    });

    test('capture charges the captured length to the assign score', function (bool $compiled) {
        // Several sibling bodies of differing lengths, so this pins the total to
        // the captured string rather than to any one body inside it.
        $context = new RenderContext;
        parseTemplate('{% capture x %}{% if true %}aaaaaa{% endif %}{% if true %}b{% endif %}{% endcapture %}', compiled: $compiled)
            ->render($context);
        expect($context->resourceLimits->getAssignScore())->toBe(7);

        // Nested captures are two variables holding 4 bytes each, so they charge
        // the same 8 as the two equivalent assigns below.
        $context = new RenderContext;
        parseTemplate('{% capture outer %}{% capture inner %}abcd{% endcapture %}{{ inner }}{% endcapture %}', compiled: $compiled)
            ->render($context);
        expect($context->resourceLimits->getAssignScore())->toBe(8);

        $context = new RenderContext;
        parseTemplate('{% assign a = "abcd" %}{% assign b = a %}', compiled: $compiled)->render($context);
        expect($context->resourceLimits->getAssignScore())->toBe(8);
    });

    test('resource limits render score', function (bool $compiled) {
        $template = parseTemplate('{% for a in (1..10) %} {% for a in (1..10) %} foo {% endfor %} {% endfor %}', compiled: $compiled);
        $context = new RenderContext(
            resourceLimits: new ResourceLimits(renderScoreLimit: 50)
        );
        expect(fn () => $template->render($context))->toThrow(ResourceLimitException::class);
        expect($context->resourceLimits->reached())->toBeTrue();

        $template = parseTemplate('{% for a in (1..100) %} foo {% endfor %}', compiled: $compiled);
        $context = new RenderContext(
            resourceLimits: new ResourceLimits(renderScoreLimit: 50)
        );
        expect(fn () => $template->render($context))->toThrow(ResourceLimitException::class);
        expect($context->resourceLimits->reached())->toBeTrue();

        $context = new RenderContext(
            resourceLimits: new ResourceLimits(renderScoreLimit: 200)
        );
        expect($template->render($context))->toBe(str_repeat(' foo ', 100));
        expect($context->resourceLimits->reached())->toBeFalse();
    });

    test('empty loop bodies count toward the render score', function (bool $compiled) {
        $template = parseTemplate('{% for a in (1..1000) %}{% endfor %}', compiled: $compiled);
        $context = new RenderContext(
            resourceLimits: new ResourceLimits(renderScoreLimit: 50)
        );
        expect(fn () => $template->render($context))->toThrow(ResourceLimitException::class);
    });

    test('size, first, last and slice do not materialize huge ranges', function (bool $compiled) {
        assertTemplateResult(
            sprintf('%d|1|%d|%d,%d', PHP_INT_MAX, PHP_INT_MAX, PHP_INT_MAX - 1, PHP_INT_MAX),
            '{% assign r = (x..y) %}{{ r | size }}|{{ r | first }}|{{ r | last }}|{{ r | slice: -2, 2 | join: "," }}',
            ['x' => 1, 'y' => PHP_INT_MAX],
            compiled: $compiled,
        );
        assertTemplateResult('||0|', '{% assign r = (x..y) %}{{ r | first }}|{{ r | last }}|{{ r | size }}|{{ r | slice: 0 }}', ['x' => 2, 'y' => 1], compiled: $compiled);
        assertTemplateResult('|', '{{ (1..3) | slice: -4 }}|{{ (1..3) | slice: 3 }}', compiled: $compiled);
    });

    test('slice selects range values at the PHP_INT_MAX and PHP_INT_MIN offsets', function (bool $compiled) {
        assertTemplateResult(
            sprintf('%d|0|%d', PHP_INT_MAX, PHP_INT_MAX - 1),
            '{{ (0..n) | slice: n }}|{{ (0..n) | slice: m }}|{{ (0..n) | slice: -2, 1 | join }}{{ (1..3) | slice: -4 }}',
            staticData: ['n' => PHP_INT_MAX, 'm' => PHP_INT_MIN],
            compiled: $compiled,
        );
    });

    test('slice charges the render score before materializing a range', function (bool $compiled) {
        $template = parseTemplate('{{ (1..y) | slice: 0, y | size }}', compiled: $compiled);
        $context = new RenderContext(staticData: ['y' => PHP_INT_MAX], resourceLimits: new ResourceLimits(renderScoreLimit: 1000));

        expect(fn () => $template->render($context))->toThrow(ResourceLimitException::class);
    });

    test('array filters charge the render score for each item', function (bool $compiled, string $filter) {
        $template = parseTemplate('{{ (1..3000000) | '.$filter.' }}', compiled: $compiled);
        $context = new RenderContext(resourceLimits: new ResourceLimits(renderScoreLimit: 1000));
        expect(fn () => $template->render($context))->toThrow(ResourceLimitException::class);

        $template = parseTemplate('{{ items | '.$filter.' }}', compiled: $compiled);
        $items = fn () => yield from range(1, 100);

        $context = new RenderContext(data: ['items' => $items()], resourceLimits: new ResourceLimits(renderScoreLimit: 50));
        expect(fn () => $template->render($context))->toThrow(ResourceLimitException::class);

        $context = new RenderContext(data: ['items' => $items()], resourceLimits: new ResourceLimits(renderScoreLimit: 1000));
        $template->render($context);
        expect($context->resourceLimits->reached())->toBeFalse();
    })->with(['join', 'sum', 'reverse', 'sort', 'uniq', 'compact']);

    test('resource limits abort rendering after first error', function (bool $compiled) {
        $template = parseTemplate('{% for a in (1..100) %} foo1 {% endfor %} bar {% for a in (1..100) %} foo2 {% endfor %}', compiled: $compiled);
        $context = new RenderContext(
            options: new RenderContextOptions(rethrowErrors: false),
            resourceLimits: new ResourceLimits(renderScoreLimit: 50)
        );
        expect(fn () => $template->render($context))->toThrow(ResourceLimitException::class);
        expect($context->resourceLimits->reached())->toBeTrue();
    });

    test('resource limits get updated even if no limits are set', function (bool $compiled) {
        $template = parseTemplate('{% for a in (1..100) %}x{% assign foo = 1 %} {% endfor %}', compiled: $compiled);
        $context = new RenderContext;
        $template->render($context);

        expect($context->resourceLimits)
            ->reached()->toBeFalse()
            ->getAssignScore()->toBeGreaterThan(0)
            ->getCumulativeAssignScore()->toBeGreaterThan(0)
            ->getRenderScore()->toBeGreaterThan(0)
            ->getCumulativeRenderScore()->toBeGreaterThan(0);
    });

    test('cumulative render score accumulates across repeated partial renders', function (bool $compiled) {
        $environment = testEnvironmentFactory($compiled)
            ->setFilesystem(new StubFileSystem(['snippet' => 'x']))->build();

        $template = testParseString($environment, '{% render "snippet" %}');
        $context = $environment->newRenderContext(resourceLimits: new ResourceLimits(cumulativeRenderScoreLimit: 3));

        expect($template->render($context))->toBe('x');
        expect($context->resourceLimits->getRenderScore())->toBeGreaterThan(0)
            ->and($context->resourceLimits->getCumulativeRenderScore())->toBeGreaterThan(0);

        $context->resourceLimits->reset();

        expect(fn () => $template->render($context))->toThrow(ResourceLimitException::class);
    });

    test('cumulative assign score accumulates across repeated partial renders', function (bool $compiled) {
        $environment = testEnvironmentFactory($compiled)
            ->setFilesystem(new StubFileSystem(['snippet' => '{% capture foo %}ab{% endcapture %}']))->build();

        $template = testParseString($environment, '{% render "snippet" %}');
        $context = $environment->newRenderContext(resourceLimits: new ResourceLimits(cumulativeAssignScoreLimit: 3));

        expect($template->render($context))->toBe('');
        expect($context->resourceLimits->getAssignScore())->toBe(2)
            ->and($context->resourceLimits->getCumulativeAssignScore())->toBe(2);

        $context->resourceLimits->reset();

        expect(fn () => $template->render($context))->toThrow(ResourceLimitException::class);
    });

    test('render length persists between blocks', function (bool $compiled) {
        $template = parseTemplate('{% if true %}aaaa{% endif %}', compiled: $compiled);
        $context = new RenderContext(resourceLimits: new ResourceLimits(renderLengthLimit: 3));
        expect(fn () => $template->render($context))->toThrow(ResourceLimitException::class);
        $context = new RenderContext(resourceLimits: new ResourceLimits(renderLengthLimit: 4));
        expect($template->render($context))->toBe('aaaa');

        $template = parseTemplate('{% if true %}aaaa{% endif %}{% if true %}bbb{% endif %}', compiled: $compiled);
        $context = new RenderContext(resourceLimits: new ResourceLimits(renderLengthLimit: 6));
        expect(fn () => $template->render($context))->toThrow(ResourceLimitException::class);
        $context = new RenderContext(resourceLimits: new ResourceLimits(renderLengthLimit: 7));
        expect($template->render($context))->toBe('aaaabbb');

        $template = parseTemplate('{% if true %}a{% endif %}{% if true %}b{% endif %}{% if true %}a{% endif %}{% if true %}b{% endif %}{% if true %}a{% endif %}{% if true %}b{% endif %}', compiled: $compiled);
        $context = new RenderContext(resourceLimits: new ResourceLimits(renderLengthLimit: 5));
        expect(fn () => $template->render($context))->toThrow(ResourceLimitException::class);
        $context = new RenderContext(resourceLimits: new ResourceLimits(renderLengthLimit: 6));
        expect($template->render($context))->toBe('ababab');
    });

    test('render length uses number of bytes not characters', function (bool $compiled) {
        $template = parseTemplate('{% if true %}すごい{% endif %}', compiled: $compiled);
        $context = new RenderContext(resourceLimits: new ResourceLimits(renderLengthLimit: 8));
        expect(fn () => $template->render($context))->toThrow(ResourceLimitException::class);
        $context = new RenderContext(resourceLimits: new ResourceLimits(renderLengthLimit: 9));
        expect($template->render($context))->toBe('すごい');
    });

    test('undefined variables', function (bool $compiled, bool $strict) {
        $environment = testEnvironmentFactory($compiled)
            ->setRethrowErrors(false)
            ->setStrictVariables($strict)->build();

        $template = parseTemplate('{{x}} {{y}} {{z.a}} {{z.b}} {{z.c.d}}', compiled: $compiled);
        $context = $environment->newRenderContext(
            staticData: [
                'x' => 33,
                'z' => ['a' => 32, 'c' => ['e' => 31]],
            ],
        );

        expect($template->render($context))->toBe('33  32  ');

        if ($strict) {
            expect($template->getErrors())
                ->toHaveCount(3)
                ->{0}->toBeInstanceOf(UndefinedVariableException::class)
                ->{0}->getMessage()->toBe('Variable `y` not found')
                ->{1}->toBeInstanceOf(UndefinedVariableException::class)
                ->{1}->getMessage()->toBe('Variable `z.b` not found')
                ->{2}->toBeInstanceOf(UndefinedVariableException::class)
                ->{2}->getMessage()->toBe('Variable `z.c.d` not found');
        } else {
            expect($template->getErrors())->toBeEmpty();
        }
    })->with([
        'strict' => true,
        'default' => false,
    ]);

    test('null value does not throw exception', function (bool $compiled, bool $strict) {
        $template = parseTemplate('some{{x}}thing', compiled: $compiled);
        $context = new RenderContext(
            staticData: [
                'x' => null,
            ],
            options: new RenderContextOptions(
                strictVariables: $strict,
                rethrowErrors: false,
            )
        );

        expect($template->render($context))->toBe('something');

        expect($template->getErrors())
            ->toHaveCount(0);
    })->with([
        'strict' => true,
        'default' => false,
    ]);

    test('undefined drop method', function (bool $compiled, bool $strict) {
        $environment = testEnvironmentFactory($compiled)
            ->setRethrowErrors(false)
            ->setStrictVariables($strict)->build();

        $template = parseTemplate('{{ d.text }} {{ d.undefined }}', compiled: $compiled);
        $context = $environment->newRenderContext(
            staticData: [
                'd' => new \Keepsuit\Liquid\Tests\Stubs\TextDrop,
            ],
        );

        expect($template->render($context))->toBe('text1 ');

        if ($strict) {
            expect($template->getErrors())
                ->toHaveCount(1)
                ->{0}->toBeInstanceOf(UndefinedVariableException::class);
        } else {
            expect($template->getErrors())->toBeEmpty();
        }
    })->with([
        'strict' => true,
        'default' => false,
    ]);

    test('undefined drop method throw exception', function (bool $compiled, bool $strict) {
        $environment = testEnvironmentFactory($compiled)
            ->setRethrowErrors(true)
            ->setStrictVariables($strict)->build();

        $template = parseTemplate('{{ d.text }} {{ d.undefined }}', compiled: $compiled);
        $context = $environment->newRenderContext(
            staticData: [
                'd' => new \Keepsuit\Liquid\Tests\Stubs\TextDrop,
            ],
        );

        if ($strict) {
            expect(fn () => $template->render($context))->toThrow(UndefinedVariableException::class);
        } else {
            expect($template->render($context))->toBe('text1 ');
        }
    })->with([
        'strict' => true,
        'default' => false,
    ]);

    test('undefined filter', function (bool $compiled, bool $strict) {
        $environment = testEnvironmentFactory($compiled)
            ->setRethrowErrors(false)
            ->setStrictFilters($strict)->build();

        $template = parseTemplate('{{a}} {{x | upcase | somefilter1 | somefilter2 | capitalize}}', $environment, compiled: $compiled);
        $context = $environment->newRenderContext(
            staticData: [
                'a' => 123,
                'x' => 'foo',
            ],
        );

        if ($strict) {
            expect($template->render($context))->toBe('123 ');

            expect($template->getErrors())
                ->toHaveCount(1)
                ->{0}->toBeInstanceOf(UndefinedFilterException::class);
        } else {
            expect($template->render($context))->toBe('123 Foo');

            expect($template->getErrors())->toBeEmpty();
        }
    })->with([
        'strict' => true,
        'default' => false,
    ]);

    test('undefined filter throw exception', function (bool $compiled, bool $strict) {
        $environment = testEnvironmentFactory($compiled)
            ->setRethrowErrors(true)
            ->setStrictFilters($strict)->build();

        $template = parseTemplate('{{a}} {{x | upcase | somefilter1 | somefilter2 | capitalize}}', compiled: $compiled);
        $context = $environment->newRenderContext(
            staticData: [
                'a' => 123,
                'x' => 'foo',
            ],
        );

        if ($strict) {
            expect(fn () => $template->render($context))->toThrow(UndefinedFilterException::class);
        } else {
            expect($template->render($context))->toBe('123 Foo');
        }
    })->with([
        'strict' => true,
        'default' => false,
    ]);

    test('range literals works as expected', function (bool $compiled) {
        assertTemplateResult('1..5', '{% assign foo = (x..y) %}{{ foo }}', ['x' => 1, 'y' => 5], compiled: $compiled);
        assertTemplateResult('12345', '{% assign nums = (x..y) %}{% for num in nums %}{{ num }}{% endfor %}', ['x' => 1, 'y' => 5], compiled: $compiled);
    });
})->with('template backends');
