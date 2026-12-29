<?php

declare(strict_types=1);

namespace FlipbookKit\Http;

use Closure;
use FlipbookKit\Models\Hotspot;
use FlipbookKit\Models\Version;
use FlipbookKit\Storage\Delivery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Factory as Validator;
use Symfony\Component\HttpFoundation\Response;

/** The videos on the pages: for the publisher, and their files for readers. */
final class HotspotController
{
    public function __construct(
        private readonly Access $access,
        private readonly Validator $validator,
        private readonly Delivery $delivery,
    ) {}

    /** On the PDF that is online or, before that, the latest. A video file is uploaded afterwards: see docs/videos.md. */
    public function store(Request $request, int $publication): JsonResponse
    {
        $publication = $this->access->published($request, $publication);
        $version = $publication->currentVersion ?? $publication->latestVersion ?? abort(409);
        $hotspot = $version->hotspots()->create($this->input($request, $version, null) + ['provider' => 'file']);

        return new JsonResponse(self::describe($hotspot), 201);
    }

    /** Changes only what is given. */
    public function update(Request $request, int $video): JsonResponse
    {
        $hotspot = $this->hotspot($request, $video);
        $hotspot->fill($this->input($request, $hotspot->version, $hotspot));
        if ($hotspot->isDirty('provider')) {
            $hotspot->forceFill(['disk' => null]);
        }
        $hotspot->save();

        return new JsonResponse(self::describe($hotspot));
    }

    public function destroy(Request $request, int $video): JsonResponse
    {
        $this->hotspot($request, $video)->delete();

        return new JsonResponse(['deleted' => $video]);
    }

    /** For readers, in ranges, so that they can jump to any place in it. */
    public function file(Request $request, int $video): Response
    {
        $hotspot = Hotspot::query()->find($video);
        abort_unless($hotspot !== null && $hotspot->disk !== null && $hotspot->video !== null && $this->access->mayRead($request, $hotspot->version), 404);
        abort_unless($this->access->maySeePage($request, $hotspot->version, $hotspot->page), 403);

        return $this->delivery->respond($request, $hotspot->disk, $hotspot->video, str_ends_with($hotspot->video, '.webm') ? 'video/webm' : 'video/mp4');
    }

    /** @return array<string, mixed> */
    public static function describe(Hotspot $hotspot): array
    {
        return $hotspot->only(['id', 'page', 'x', 'y', 'width', 'height', 'title', 'provider'])
            + ['address' => $hotspot->address(), 'ready' => $hotspot->video !== null];
    }

    /** @return array<string, mixed> */
    private function input(Request $request, Version $version, ?Hotspot $hotspot): array
    {
        $rule = $hotspot === null ? 'required' : 'sometimes|required';
        $given = $request->all();
        // Whether it stays on the page depends on both, also when only one changes.
        foreach ([['x', 'width'], ['y', 'height']] as $pair) {
            if ($hotspot !== null && array_intersect_key($given, array_flip($pair)) !== []) {
                $given += $hotspot->only($pair);
            }
        }
        $rest = static fn (string $start): float => 1.0001 - (is_numeric($given[$start] ?? null) ? (float) $given[$start] : 0);
        $input = $this->validator->make($given, [
            'page' => "$rule|integer|min:1|max:".($version->page_count ?? 1_000_000),
            'title' => "$rule|string|max:255",
            // Null for a file that is uploaded afterwards.
            'address' => ['nullable', 'string', 'max:500', static function (string $name, string $value, Closure $fail): void {
                if (Hotspot::fromAddress($value) === null) {
                    $fail('validation.url')->translate();
                }
            }],
            'x' => "$rule|numeric|min:0|max:0.99", 'y' => "$rule|numeric|min:0|max:0.99",
            'width' => "$rule|numeric|min:0.01|max:{$rest('x')}", 'height' => "$rule|numeric|min:0.01|max:{$rest('y')}",
        ])->validate();
        $address = $input['address'] ?? null;
        unset($input['address']);

        return $input + ($address === null ? [] : Hotspot::fromAddress($address));
    }

    private function hotspot(Request $request, int $id): Hotspot
    {
        $hotspot = Hotspot::query()->find($id);
        // Also asks people who are not signed in to do so first.
        $this->access->published($request, $hotspot === null ? 0 : $hotspot->version->publication_id);

        return $hotspot ?? abort(404);
    }
}
