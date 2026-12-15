<?php

use Keepsuit\Liquid\Compiler;
use Keepsuit\Liquid\Concerns;
use Keepsuit\Liquid\Drop;
use Keepsuit\Liquid\Environment;
use Keepsuit\Liquid\EnvironmentFactory;
use Keepsuit\Liquid\ErrorHandlers;
use Keepsuit\Liquid\Extensions;
use Keepsuit\Liquid\FileSystems;
use Keepsuit\Liquid\Filters;
use Keepsuit\Liquid\Nodes;
use Keepsuit\Liquid\Parse;
use Keepsuit\Liquid\ParsedTemplate;
use Keepsuit\Liquid\Profiler;
use Keepsuit\Liquid\Render;
use Keepsuit\Liquid\Support;
use Keepsuit\Liquid\Tag;
use Keepsuit\Liquid\TagBlock;
use Keepsuit\Liquid\Tags;
use Keepsuit\Liquid\Template;
use Keepsuit\Liquid\TemplatesCache;

// Every class in src/ is either listed here or marked @internal.
const PUBLIC_API = [
    Environment::class,
    EnvironmentFactory::class,
    Template::class,
    ParsedTemplate::class,
    Tag::class,
    TagBlock::class,
    Drop::class,
    Filters\FiltersProvider::class,
    Extensions\Extension::class,
    Concerns\ContextAware::class,
    TemplatesCache\MemoryTemplatesCache::class,
    TemplatesCache\FilesystemTemplatesCache::class,
    TemplatesCache\CompiledTemplatesCache::class,
    TemplatesCache\SerializeTemplatesCache::class,
    TemplatesCache\VarExportTemplatesCache::class,
    FileSystems\LocalFileSystem::class,
    ErrorHandlers\DefaultErrorHandler::class,
    Render\RenderContext::class,
    Render\RenderContextOptions::class,
    Render\ResourceLimits::class,
    Parse\ParseContext::class,
    Parse\TagParseContext::class,
    Parse\TokenStream::class,
    Parse\Token::class,
    Parse\TokenType::class,
    Compiler\CompilerContext::class,
    Compiler\UnsupportedNodeException::class,
    Nodes\Node::class,
    Nodes\BodyNode::class,
    Nodes\VariableLookup::class,
    Nodes\Range::class,
    Support\OutputsBag::class,
    Support\UndefinedVariable::class,
    Support\TagRegistry::class,
    Support\FilterRegistry::class,
    Profiler\Profiler::class,
    Profiler\Profile::class,
    Profiler\ProfileType::class,
    Extensions\ProfilerExtension::class,
    Filters\Custom\TernaryFilter::class,
    Tags\Custom\DynamicRenderTag::class,
];

const PUBLIC_API_NAMESPACES = ['Contracts', 'Attributes', 'Exceptions'];

test('every class is either public API or @internal', function () {
    $src = dirname(__DIR__, 2).'/src';
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($src, FilesystemIterator::SKIP_DOTS));

    $misplaced = [];
    foreach ($files as $file) {
        $relative = substr($file->getPathname(), strlen($src) + 1, -strlen('.php'));
        $class = 'Keepsuit\\Liquid\\'.str_replace('/', '\\', $relative);

        $public = in_array($class, PUBLIC_API, true)
            || in_array(explode('/', $relative)[0], PUBLIC_API_NAMESPACES, true);
        $internal = str_contains((new ReflectionClass($class))->getDocComment() ?: '', '@internal');

        if ($public === $internal) {
            $misplaced[] = $class.($internal ? ' is public API but marked @internal' : ' is neither public API nor @internal');
        }
    }

    expect($misplaced)->toBe([]);
});
