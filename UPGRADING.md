# Upgrading

## From 0.14 to 1.0

### High impact

#### Drop methods of PHP built-in interfaces are hidden from templates

Methods a drop gets from PHP built-in interfaces (`count`, `jsonSerialize`, `getIterator`, `Iterator` methods, ...) are no longer reachable from templates, so `{{ drop.count }}` renders nothing.

- For iterable drops, use the `size` filter: `{{ drop | size }}`.
- For a drop that is only `Countable`, add a `size()` method or mark `count()` with `#[Expose]`:

```php
use Keepsuit\Liquid\Attributes\Expose;

class CartDrop extends Drop implements Countable
{
    #[Expose]
    public function count(): int
    {
        return count($this->items);
    }
}
```

A `Traversable` drop's own public `key()`, `current()`, ... methods that are not part of an implemented interface are now reachable. PHP-side `json_encode()` and iteration of drops are unchanged.

#### Hashes iterate as key/value pairs

`for`, `tablerow` and `render ... for` over an associative array now give key/value pairs, like Shopify Liquid, instead of only the values:

```diff
-{% for value in hash %}{{ value }}{% endfor %}
+{% for pair in hash %}{{ pair[1] }}{% endfor %}
```

This includes any array for which `array_is_list()` is false, such as a list with gaps left by `array_filter()`. Pass it through `array_values()` to iterate over the values. Drops, iterators and other `Traversable` objects are unchanged.

To iterate a collection as key/value pairs, pass its array (`$collection->all()`). To always get pairs, whatever the keys, pass `array_map(null, array_keys($array), $array)`.

### Medium impact

#### Render-time outputs are no longer stored on the template

Outputs pushed while rendering stay on the render context: `Template::getState()->outputs` holds only the outputs collected while parsing, so renders of the same template no longer accumulate them. Read them from the render context, which also holds the parse-time outputs:

```diff
-$template->render($environment->newRenderContext());
-$outputs = $template->getState()->outputs->all();
+$template->render($context = $environment->newRenderContext());
+$outputs = $context->getOutputs()->all();
```

#### Global `Condition` operators removed

`Condition::registerOperator()`, `Condition::deleteOperator()` and `Condition::resetOperators()` are removed, with no replacement. Built-in operators (`==`, `!=`, `<>`, `<`, `>`, `<=`, `>=`, `contains`) can no longer be overridden, and an unknown operator on a hand-built `Condition` always raises `SyntaxException`.

#### `FilesystemTemplatesCache` renamed to `FileSystemTemplatesCache`

Update references to `Keepsuit\Liquid\TemplatesCache\FilesystemTemplatesCache`:

```diff
-use Keepsuit\Liquid\TemplatesCache\FilesystemTemplatesCache;
+use Keepsuit\Liquid\TemplatesCache\FileSystemTemplatesCache;
```

No alias is provided: the old name differs only in case, and on case-sensitive file systems it fails to autoload.

#### `Profiler::serialize()` and `Profile::serialize()` renamed to `toArray()`

```diff
-$profiler->serialize();
+$profiler->toArray();
```

### Low impact

#### Public API declared

Classes and members outside the public API are marked `@internal` and may change in any release. Code using them keeps working but has no backward compatibility guarantee and may be flagged by static analysis.

`RenderContextOptions`, `ProfileSnapshot` and `MissingValue` are now `final`.

#### `EnvironmentFactory::setFilesystem()` renamed to `setFileSystem()`

Existing calls keep working, since PHP method names are case-insensitive, but PHPStan reports the old casing as an error (`method.nameCase`). Update the calls:

```diff
-EnvironmentFactory::new()->setFilesystem($fileSystem);
+EnvironmentFactory::new()->setFileSystem($fileSystem);
```
