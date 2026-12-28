<?php

declare(strict_types=1);

namespace FlipbookKit\Processing;

enum RunResult
{
    /** The step is done and another one follows. */
    case Advanced;
    case Finished;
    case Failed;

    /** Someone else is working on it. */
    case Busy;

    /** There was nothing to do. */
    case Idle;
}
