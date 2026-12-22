<?php

declare(strict_types=1);

namespace Jul6Art\LazySymfony\Panel;

use Symfony\Component\ErrorHandler\ErrorRenderer\FileLinkFormatter;

/**
 * From a controller to its place in the editor, according to "framework.ide".
 */
final readonly class SourceLinker
{
    public function __construct(private ?FileLinkFormatter $formatter = null)
    {
    }

    public function link(string $controller): ?string
    {
        $method = self::reflect($controller);
        $file = $method?->getFileName();
        if (!$method instanceof \ReflectionMethod || !\is_string($file)) {
            return null;
        }

        return $this->at($file, (int) $method->getStartLine());
    }

    public function at(string $file, int $line): ?string
    {
        return $this->formatter?->format($file, $line) ?: null;
    }

    public function file(string $controller): ?string
    {
        return self::reflect($controller)?->getFileName() ?: null;
    }

    private static function reflect(string $controller): ?\ReflectionMethod
    {
        [$class, $method] = explode('::', $controller, 2) + [1 => '__invoke'];
        try {
            return method_exists($class, $method) ? new \ReflectionMethod($class, $method) : null;
        } catch (\Throwable) {
            // A class that does not compile is a normal state of a project at work.
            return null;
        }
    }
}
