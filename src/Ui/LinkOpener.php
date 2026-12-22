<?php

declare(strict_types=1);

namespace Jul6Art\LazySymfony\Ui;

use Symfony\Component\Process\Process;

final class LinkOpener
{
    public static function open(string $url): bool
    {
        $command = self::command($url, \PHP_OS_FAMILY);
        if (null === $command) {
            return false;
        }
        try {
            return new Process($command, timeout: 5)->run() < 1;
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * The link comes from the application: it has to look like a URL, and it never goes through a shell.
     *
     * @return list<string>|null
     */
    public static function command(string $url, string $system): ?array
    {
        if (1 !== preg_match('~^[a-z][a-z0-9+.-]*://[^\s\x00-\x1f]+$~i', $url)) {
            return null;
        }

        return match ($system) {
            'Darwin' => ['open', $url],
            'Windows' => ['rundll32', 'url.dll,FileProtocolHandler', $url],
            default => ['xdg-open', $url],
        };
    }
}
