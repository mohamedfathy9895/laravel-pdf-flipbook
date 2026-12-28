<?php

declare(strict_types=1);

namespace FlipbookKit\Compression;

/** What happened to a PDF, and why. Only Compressed means there is a new file. */
enum Outcome: string
{
    case Compressed = 'compressed';
    case BelowThreshold = 'below_threshold';
    case ToolMissing = 'tool_missing';
    case ToolFailed = 'tool_failed';
    case TimedOut = 'timed_out';
    case NotSmaller = 'not_smaller';
    case PagesUnknown = 'pages_unknown';
    case PagesChanged = 'pages_changed';
}
