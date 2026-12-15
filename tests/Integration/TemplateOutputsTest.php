<?php

use Keepsuit\Liquid\Parse\TagParseContext;
use Keepsuit\Liquid\Render\RenderContext;
use Keepsuit\Liquid\Tag;
use Keepsuit\Liquid\Tags\Custom\DynamicRenderTag;
use Keepsuit\Liquid\Tests\Stubs\StubFileSystem;

class OutputsPushTestTag extends Tag
{
    public static function tagName(): string
    {
        return 'push_output';
    }

    public function parse(TagParseContext $context): static
    {
        $context->getParseContext()->getOutputs()->push('parsed', 'p');

        return $this;
    }

    public function render(RenderContext $context): string
    {
        $context->getOutputs()->push('rendered', 'r');

        return '';
    }
}

test('render-time outputs do not accumulate across renders', function (bool $compiled) {
    $environment = testEnvironmentFactory($compiled)->registerTag(OutputsPushTestTag::class)->build();
    $template = testParseString($environment, '{% push_output %}');

    foreach (range(1, 3) as $_) {
        $context = $environment->newRenderContext();
        $template->render($context);

        expect($context->getOutputs()->all())->toBe(['parsed' => ['p'], 'rendered' => ['r']]);
    }

    expect($template->getState()->outputs->all())->toBe(['parsed' => ['p']]);
})->with('template backends');

test('render-time outputs of partials loaded lazily are kept per render', function (bool $compiled) {
    $environment = testEnvironmentFactory($compiled)
        ->registerTag(OutputsPushTestTag::class)
        ->registerTag(DynamicRenderTag::class)
        ->setFileSystem(new StubFileSystem(partials: ['part' => '{% push_output %}']))
        ->setLazyParsing(true)
        ->build();
    $template = testParseString($environment, "{% assign name = 'part' %}{% render name %}");

    expect($environment->templatesCache->has('part'))->toBeFalse();

    foreach (range(1, 3) as $_) {
        $context = $environment->newRenderContext();
        $template->render($context);

        expect($context->getOutputs()->all())->toBe(['parsed' => ['p'], 'rendered' => ['r']]);
    }
})->with('template backends');
