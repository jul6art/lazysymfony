<?php

declare(strict_types=1);

namespace Jul6Art\LazySymfony\Panel;

/**
 * A color, never the only way to tell something: a terminal may have none.
 */
enum Tone: string
{
    case Normal = 'normal';
    case Good = 'good';
    case Warning = 'warning';
    case Bad = 'bad';
    case Muted = 'muted';
}
