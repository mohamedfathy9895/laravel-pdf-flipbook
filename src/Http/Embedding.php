<?php

declare(strict_types=1);

namespace FlipbookKit\Http;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Translation\Translator;
use InvalidArgumentException;

/** The reading page inside other sites: which of them may show it, and how it looks there. See docs/embedding.md. */
final class Embedding
{
    /** What an embedded page can leave out. */
    public const PARTS = ['bar', 'sidebar', 'search', 'share', 'print', 'download', 'brand'];

    /** The size when nobody asks for another one. */
    public const WIDTH = 960;

    public const HEIGHT = 640;

    /** @param list<string> $domains such as "example.com" and "*.example.org"; "*" for all */
    public function __construct(private readonly Application $app, private readonly Translator $languages, private readonly array $domains) {}

    /** Whether any other site may show it. */
    public function isAllowed(): bool
    {
        return $this->domains !== [];
    }

    /** Browsers show the page only inside the sites named here. It also takes the place of an X-Frame-Options that the web server adds. */
    public function policy(): string
    {
        if (in_array('*', $this->domains, true)) {
            return 'frame-ancestors *';
        }
        foreach ($this->domains as $domain) {
            // Anything else could end this rule and begin another one.
            if (preg_match('~^(https?://)?(\*\.)?[a-z0-9-]+(\.[a-z0-9-]+)*(:\d{1,5})?$~iD', $domain) !== 1) {
                throw new InvalidArgumentException("\"$domain\" in embedding.domains of config/flipbook.php is not a domain. Write it like example.com or *.example.org.");
            }
        }

        return implode(' ', ["frame-ancestors 'self'", ...$this->domains]);
    }

    /** Whether this page is asked for by another page, to be shown in it. */
    public function isAsked(Request $request): bool
    {
        return $request->query->has('embed');
    }

    /** Speaks the language of the page around it, when there is a translation. */
    public function speak(Request $request): void
    {
        $language = $request->query('lang');
        if (is_string($language) && preg_match('/^[a-z]{2,3}(_[A-Za-z]{2,4})?$/D', $language) === 1 && $this->languages->hasForLocale('flipbook::pages.direction', $language)) {
            $this->app->setLocale($language);
        }
    }

    /**
     * The options of the viewer, changed as the page around it wants.
     *
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function change(Request $request, array $options, string $address): array
    {
        $hidden = $request->query('hide');
        foreach (array_intersect(self::PARTS, explode(',', is_string($hidden) ? $hidden : '')) as $part) {
            $options[$part] = $part === 'brand' ? null : false;
        }
        $theme = $request->query('theme');
        if (is_string($theme) && preg_match('/^[a-z0-9-]{1,40}$/D', $theme) === 1) {
            $options['theme'] = $theme;
        }
        if ($options['brand'] !== null) {
            // Out of the frame, to the publication itself.
            $options['brand'] = ['href' => $address, 'newWindow' => true] + $options['brand'];
        }
        $origin = $request->query('origin');

        return ['resume' => null, 'embed' => [
            // Browsers give messages to no other site than this one.
            'origin' => is_string($origin) && preg_match('~^https?://[a-z0-9.:\[\]-]{1,255}$~iD', $origin) === 1 ? $origin : null,
        ]] + $options;
    }

    /** For websites, to be pasted as it is. */
    public static function frame(string $url, string $title, int $width = self::WIDTH, int $height = self::HEIGHT): string
    {
        return '<iframe src="'.e(self::address($url)).'" title="'.e($title)."\" width=\"$width\" height=\"$height\" style=\"border:0;max-width:100%\" loading=\"lazy\" allow=\"fullscreen; clipboard-write; web-share\"></iframe>";
    }

    public static function address(string $url): string
    {
        return $url.(str_contains($url, '?') ? '&' : '?').'embed=1';
    }
}
