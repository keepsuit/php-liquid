<?php

namespace Keepsuit\Liquid\Attributes;

use Attribute;

/**
 * Exposes a drop method to the liquid context even if it is declared by a PHP built-in interface
 * (`Countable::count`, `JsonSerializable::jsonSerialize`, ...), which are hidden by default.
 */
#[Attribute(Attribute::TARGET_METHOD)]
class Expose {}
