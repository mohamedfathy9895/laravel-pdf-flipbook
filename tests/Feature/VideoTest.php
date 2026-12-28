<?php

declare(strict_types=1);

namespace FlipbookKit\Tests\Feature;

use FlipbookKit\Http\Access;
use FlipbookKit\Models\Hotspot;
use FlipbookKit\Models\Publication;
use FlipbookKit\Models\Version;
use Illuminate\Auth\GenericUser;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\TestWith;

/** Videos on the pages. */
final class VideoTest extends ProcessingTestCase
{
    private const PLACE = ['page' => 2, 'x' => 0.1, 'y' => 0.2, 'width' => 0.5, 'height' => 0.25, 'title' => 'The Nile'];

    protected function setUp(): void
    {
        parent::setUp();
        config(['flipbook.storage.disk' => 'books', 'flipbook.uploads.disk' => 'books']);
        Gate::define(Access::PUBLISH, static fn (GenericUser $user, ?Publication $publication = null): bool => $user->id === 'amal');
        $this->publishAssets();
        $this->actingAs(new GenericUser(['id' => 'amal']));
    }

    public function test_a_video_is_added_changed_and_deleted(): void
    {
        $version = $this->ready();
        $video = $this->add($version, ['address' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ'])->assertCreated()
            ->assertJson(self::PLACE + ['provider' => 'youtube', 'address' => 'https://youtu.be/dQw4w9WgXcQ', 'ready' => true])->json('id');
        self::assertSame([self::PLACE + ['youtube' => 'dQw4w9WgXcQ']], $this->given());

        $this->patchJson("/flipbook/videos/$video", ['x' => 0.5, 'address' => 'https://vimeo.com/1/ab'])->assertOk();
        self::assertSame([['x' => 0.5, 'vimeo' => '1/ab'] + self::PLACE], array_map(static fn (array $v): array => ['x' => $v['x'], 'vimeo' => $v['vimeo']] + $v, $this->given()));
        $this->patchJson("/flipbook/videos/$video", ['x' => 0.6])->assertUnprocessable()->assertJsonValidationErrorFor('width');
        $this->patchJson("/flipbook/videos/$video", ['x' => 0.6, 'width' => 0.4])->assertOk();
        $this->deleteJson("/flipbook/videos/$video")->assertOk();
        self::assertSame([], $this->given());
    }

    /** @param array<string, mixed> $input */
    #[TestWith([['page' => 0], 'page'])]
    #[TestWith([['page' => 11], 'page'])]
    #[TestWith([['title' => ''], 'title'])]
    #[TestWith([['x' => -0.1], 'x'])]
    #[TestWith([['x' => 'left'], 'x'])]
    #[TestWith([['x' => ['0']], 'x'])]
    #[TestWith([['x' => 0.6], 'width'])]
    #[TestWith([['height' => 0.9], 'height'])]
    #[TestWith([['height' => 0], 'height'])]
    #[TestWith([['address' => 'https://evil.example/video'], 'address'])]
    public function test_what_makes_no_sense_is_refused(array $input, string $field): void
    {
        $this->add($this->ready(), $input)->assertUnprocessable()->assertJsonValidationErrorFor($field);
        self::assertSame(0, Hotspot::query()->count());
    }

    public function test_a_file_is_uploaded_in_parts_and_played_in_ranges(): void
    {
        $version = $this->ready();
        $id = $this->add($version)->assertJson(['provider' => 'file', 'ready' => false])->json('id');
        self::assertSame([], $this->given(), 'nothing to play yet');
        $film = "\0\0\0\x18ftypmp42".random_bytes(150_000);
        config(['flipbook.uploads.part_megabytes' => 1]);
        $answer = $this->send($id, $film, 65_536)->assertCreated()->assertJsonPath('video.ready', true);
        self::assertSame($id, $answer->json('video.id'));
        self::assertSame(1, $version->publication->versions()->count());
        self::assertSame("http://localhost/flipbook/videos/$id/file", $this->given()[0]['src']);

        $this->app->make('auth')->forgetGuards();
        $this->get("/flipbook/videos/$id/file")->assertOk()->assertHeader('Content-Type', 'video/mp4');
        $part = $this->get("/flipbook/videos/$id/file", ['Range' => 'bytes=100-199'])->assertStatus(206);
        self::assertSame(substr($film, 100, 100), $part->streamedContent());
        $version->publication->fresh()->protectWith('open sesame')->save();
        $this->get("/flipbook/videos/$id/file")->assertNotFound();
    }

    public function test_only_videos_of_the_allowed_size_are_taken(): void
    {
        config(['flipbook.limits.max_video_megabytes' => 1, 'flipbook.limits.max_megabytes' => 5]);
        $id = $this->add($this->ready())->json('id');
        $this->send($id, "\x1A\x45\xDF\xA3 webm")->assertCreated();
        self::assertStringEndsWith('.webm', (string) Hotspot::query()->findOrFail($id)->video);
        $this->send($id, '%PDF-1.7 not a video')->assertUnprocessable()->assertJson(['error' => 'not_a_video']);
        $this->send($id, '<html><script>alert(1)</script>')->assertUnprocessable();
        $this->postJson('/flipbook/uploads', ['name' => 'v.mp4', 'bytes' => 1048577, 'video' => $id])->assertUnprocessable()->assertJson(['error' => 'too_large']);
        $this->postJson('/flipbook/uploads', ['name' => 'v.pdf', 'bytes' => 1048577])->assertOk();
        $this->postJson('/flipbook/uploads', ['name' => 'v.mp4', 'bytes' => 9, 'video' => 999])->assertNotFound();
        $this->actingAs(new GenericUser(['id' => 'other']))->postJson('/flipbook/uploads', ['name' => 'v.mp4', 'bytes' => 9, 'video' => $id])->assertForbidden();
    }

    public function test_files_are_removed_when_nothing_plays_them(): void
    {
        $version = $this->ready();
        $id = $this->add($version)->json('id');
        $this->send($id, "\0\0\0\x18ftypone");
        $first = (string) Hotspot::query()->findOrFail($id)->video;
        $this->send($id, "\0\0\0\x18ftyptwo");
        $second = (string) Hotspot::query()->findOrFail($id)->video;
        self::assertNotSame($first, $second);
        Storage::disk('books')->assertMissing($first)->assertExists($second);

        // The PDF is replaced: both PDFs play the same file.
        $next = $this->version($version->publication->fresh());
        $version->publication->fresh()->putOnline($next);
        $copy = $next->hotspots()->sole();
        self::assertSame([$second, 2, 0.1], [$copy->video, $copy->page, $copy->x]);
        self::assertStringEndsWith("/videos/{$copy->id}/file", $this->given()[0]['src']);
        $copy->update(self::PLACE + ['x' => 0.3]);
        $version->fresh()->delete();
        Storage::disk('books')->assertExists($second);
        $this->patchJson("/flipbook/videos/{$copy->id}", ['address' => 'https://youtu.be/dQw4w9WgXcQ'])->assertOk();
        Storage::disk('books')->assertMissing($second);
        self::assertNull($copy->fresh()->disk);

        $this->send($copy->id, "\0\0\0\x18ftypthree");
        $third = (string) $copy->fresh()->video;
        $version->publication->fresh()->delete();
        Storage::disk('books')->assertMissing($third);
    }

    public function test_going_back_to_an_older_pdf_brings_its_own_videos(): void
    {
        $old = $this->ready();
        $this->add($old, ['address' => 'https://youtu.be/dQw4w9WgXcQ', 'title' => 'Old']);
        $publication = $old->publication->fresh();
        $publication->putOnline($new = $this->version($publication));
        $new->hotspots()->sole()->delete();
        $publication->putOnline($old->fresh());
        self::assertSame(['Old'], array_column($this->given(), 'title'));
        $publication->fresh()->putOnline($new->fresh());
        self::assertSame([], $this->given(), 'copied only the first time');
    }

    public function test_the_page_for_publishers(): void
    {
        $version = $this->ready();
        $this->add($version, ['title' => 'A <b> & "c"', 'address' => 'https://youtu.be/dQw4w9WgXcQ']);
        $this->get("/flipbook/publications/{$version->publication_id}/videos")->assertOk()->assertSee('up to 500 MB')->assertSee(e('A <b> & \"c\"'), false);
        $empty = Publication::create(['title' => 'Empty']);
        $this->get("/flipbook/publications/{$empty->id}/videos")->assertOk()->assertDontSee('<form', false);
        $this->postJson("/flipbook/publications/{$empty->id}/videos", self::PLACE)->assertConflict();
    }

    /** @param array<string, mixed> $input */
    private function add(Version $version, array $input = []): TestResponse
    {
        return $this->postJson("/flipbook/publications/{$version->publication_id}/videos", $input + self::PLACE);
    }

    private function send(int $video, string $film, ?int $partBytes = null): TestResponse
    {
        $start = $this->postJson('/flipbook/uploads', ['name' => 'film.mp4', 'bytes' => strlen($film), 'video' => $video, 'part_bytes' => $partBytes])->assertOk();
        foreach (str_split($film, $start->json('part_bytes')) as $number => $part) {
            $answer = $this->post("/flipbook/uploads/{$start->json('id')}/parts/$number", ['sha256' => hash('sha256', $part), 'part' => UploadedFile::fake()->createWithContent('part', $part)], ['Accept' => 'application/json']);
            if ($answer->getStatusCode() !== 200) {
                return $answer;
            }
        }

        return $this->postJson("/flipbook/uploads/{$start->json('id')}/finish", ['sha256' => hash('sha256', $film)]);
    }

    /** @return list<array<string, mixed>> what the viewer gets */
    private function given(): array
    {
        preg_match('~<main data-flipbook="([^"]+)"~', (string) $this->get('/read/spring')->getContent(), $m);

        return json_decode(html_entity_decode($m[1]), true, flags: JSON_THROW_ON_ERROR)['videos'] ?? [];
    }

    /** As if it had been processed. */
    private function ready(): Version
    {
        $publication = Publication::create(['title' => 'Spring', 'state' => 'published']);
        $publication->putOnline($version = $this->version($publication));

        return $version;
    }

    private function version(Publication $publication): Version
    {
        $version = $this->upload(__FILE__, 'books', $publication, $publication->versions()->count() + 1);
        $version->forceFill(['status' => 'ready', 'step' => null, 'page_count' => 10])->save();

        return $version;
    }
}
