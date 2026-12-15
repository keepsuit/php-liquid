<?php

namespace Keepsuit\Liquid;

use Keepsuit\Liquid\Render\RenderContext;

interface Template
{
    public function render(RenderContext $context): string;

    /**
     * @return \Generator<string>
     */
    public function stream(RenderContext $context): \Generator;

    /** @internal */
    public function getState(): TemplateSharedState;

    /**
     * @return array<\Throwable>
     */
    public function getErrors(): array;

    public function name(): ?string;
}
