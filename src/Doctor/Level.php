<?php

declare(strict_types=1);

namespace FlipbookKit\Doctor;

enum Level: string
{
    case Ok = 'ok';

    /** Publishing works, but something is missing or slower. */
    case Warning = 'warning';

    /** Publishing does not work. */
    case Error = 'error';
}
