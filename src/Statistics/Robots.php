<?php

declare(strict_types=1);

namespace FlipbookKit\Statistics;

/** Tells programs from people by the name that they give. Programs that pretend to be people are not found. */
final class Robots
{
    /** Search engines, previews of links, and browsers without a person. */
    private const NAMES = '~(?<!cu)bot(?:\b|_)|crawl|spider|slurp|preview|headless|phantomjs|puppeteer|playwright|selenium|lighthouse|pagespeed|monitor|uptime|pingdom'
        .'|facebookexternalhit|facebookcatalog|whatsapp|telegram|skype|slack|discord|linkedin|pinterest|embedly|vkshare|iframely|bingpreview|mediapartners|google-|feedfetcher'
        .'|curl|wget|libwww|python|java/|okhttp|go-http|node-fetch|axios|undici|httpclient|php/|guzzle|ruby|perl|scrapy|httrack|archive\.org|ia_archiver~i';

    public static function is(?string $agent): bool
    {
        // Every browser names itself.
        return $agent === null || trim($agent) === '' || preg_match(self::NAMES, $agent) === 1;
    }
}
