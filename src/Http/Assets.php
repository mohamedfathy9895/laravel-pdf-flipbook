<?php

declare(strict_types=1);

namespace FlipbookKit\Http;

use Illuminate\Contracts\Routing\UrlGenerator;
use RuntimeException;

/** The scripts and styles in the public folder of the site, put there by vendor:publish. */
final class Assets
{
    /** The folder inside the public one. */
    public const FOLDER = 'vendor/flipbook';

    public const COMMAND = 'php artisan vendor:publish --tag=flipbook-assets --force';

    private ?string $version = null;

    /** @param string $public the public folder of the site */
    public function __construct(private readonly UrlGenerator $urls, private readonly string $public) {}

    /** @return array<string, string> from => to, for vendor:publish */
    public static function toPublish(string $public): array
    {
        $resources = dirname(__DIR__, 2).'/resources';

        return array_fill_keys(["$resources/dist", "$resources/js", "$resources/css"], $public.'/'.self::FOLDER);
    }

    /**
     * On the site itself, not on a CDN: browsers run the worker of PDF.js only
     * from the site it is used on. The address changes with the files, so that
     * browsers do not keep old ones.
     */
    public function url(string $file): string
    {
        if (! is_file("$this->public/".self::FOLDER."/$file")) {
            throw new RuntimeException('The scripts of the flipbook package are not in the public folder. Run: '.self::COMMAND);
        }

        return $this->urls->to(self::FOLDER."/$file").'?v='.($this->version ??= $this->version());
    }

    /** @return list<string> files that are missing or differ from those of the package */
    public function outdated(): array
    {
        $found = [];
        foreach (self::toPublish($this->public) as $from => $to) {
            foreach (glob("$from/*.*") ?: [] as $file) {
                $name = basename($file);
                if (! is_file("$to/$name") || sha1_file($file) !== sha1_file("$to/$name")) {
                    $found[] = $name;
                }
            }
        }

        return $found;
    }

    /** The scripts load each other, so all have the version of the newest. */
    private function version(): string
    {
        $files = glob("$this->public/".self::FOLDER.'/*.*') ?: [];

        return dechex(max(array_map(filemtime(...), $files)));
    }
}
