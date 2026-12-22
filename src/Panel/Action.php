<?php

declare(strict_types=1);

namespace Jul6Art\LazySymfony\Panel;

final readonly class Action
{
    /**
     * The keys of the interface itself.
     */
    public const string RESERVED = 'gjklnoqy';

    /**
     * @param string                           $key          one letter, among those the interface leaves free
     * @param \Closure(string, string): string $run          receives the id of the row and what was typed, returns what to show.
     *                                                       An exception shows its message
     * @param bool                             $mutates      whether it changes something: it is then confirmed, and refused
     *                                                       outside of the dev environment
     * @param bool                             $irreversible whether the id of the row has to be typed to confirm
     * @param string|null                      $prompt       asks for a value first, with this label
     */
    public function __construct(
        public string $id,
        public string $key,
        public string $label,
        public \Closure $run,
        public bool $mutates = true,
        public bool $irreversible = false,
        public ?string $prompt = null,
    ) {
        if (1 !== preg_match('/^[a-z]$/', $key) || str_contains(self::RESERVED, $key)) {
            throw new \InvalidArgumentException(\sprintf('The key "%s" of the action "%s" must be a lowercase letter other than %s.', $key, $id, implode(', ', str_split(self::RESERVED))));
        }
    }
}
