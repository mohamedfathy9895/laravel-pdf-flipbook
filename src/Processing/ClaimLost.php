<?php

declare(strict_types=1);

namespace FlipbookKit\Processing;

use RuntimeException;

/** The version was deleted, or taken over by someone else, during a step. */
final class ClaimLost extends RuntimeException {}
