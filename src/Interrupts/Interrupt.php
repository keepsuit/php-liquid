<?php

namespace Keepsuit\Liquid\Interrupts;

/**
 * @internal
 */
class Interrupt
{
    public function __construct(
        public readonly string $message = 'interrupt'
    ) {}
}
