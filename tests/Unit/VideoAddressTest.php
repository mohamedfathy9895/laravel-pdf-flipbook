<?php

declare(strict_types=1);

namespace FlipbookKit\Tests\Unit;

use FlipbookKit\Models\Hotspot;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class VideoAddressTest extends TestCase
{
    #[TestWith(['https://www.youtube.com/watch?v=dQw4w9WgXcQ&list=x&t=9', 'youtube dQw4w9WgXcQ'])]
    #[TestWith(['youtu.be/dQw4w9WgXcQ?si=abc', 'youtube dQw4w9WgXcQ'])]
    #[TestWith([' https://m.youtube.com/shorts/dQw4w9WgXcQ ', 'youtube dQw4w9WgXcQ'])]
    #[TestWith(['https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ', 'youtube dQw4w9WgXcQ'])]
    #[TestWith(['https://vimeo.com/76979871', 'vimeo 76979871'])]
    #[TestWith(['https://vimeo.com/76979871/8272103f6e?share=copy', 'vimeo 76979871/8272103f6e'])]
    #[TestWith(['https://player.vimeo.com/video/76979871?h=8272103f6e', 'vimeo 76979871/8272103f6e'])]
    #[TestWith(['https://vimeo.com/channels/staffpicks/76979871', 'vimeo 76979871'])]
    #[TestWith(['https://youtube.com.evil.example/watch?v=dQw4w9WgXcQ', null])]
    #[TestWith(['https://evil.example/?u=https://youtu.be/dQw4w9WgXcQ', null])]
    #[TestWith(['https://www.youtube.com/watch?v[]=dQw4w9WgXcQ', null])]
    #[TestWith(['https://www.youtube.com/@channel', null])]
    #[TestWith(['https://youtu.be/dQw4w9WgXcQ"onload=x', null])]
    #[TestWith(['https://vimeo.com/about', null])]
    #[TestWith(['javascript:alert(1)', null])]
    #[TestWith(['http://', null])]
    #[TestWith(['', null])]
    public function test_only_videos_of_known_sites_are_taken(string $address, ?string $wanted): void
    {
        $found = Hotspot::fromAddress($address);
        self::assertSame($wanted, $found === null ? null : implode(' ', $found));
    }
}
