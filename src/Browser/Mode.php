<?php

declare(strict_types=1);

namespace Jul6Art\LazySymfony\Browser;

enum Mode
{
    case Rows;
    case Detail;
    case Help;
    case Search;
    case Prompt;
    case Confirm;
    case Message;
}
