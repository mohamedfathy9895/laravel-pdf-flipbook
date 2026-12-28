<?php

declare(strict_types=1);

namespace FlipbookKit\Http;

use FlipbookKit\Articles\Relocator;
use FlipbookKit\Limits\PdfRejected;
use FlipbookKit\Models\Version;
use FlipbookKit\Models\VersionStatus;
use FlipbookKit\Processing\BrowserSupplied;
use FlipbookKit\Processing\Processor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Factory as Validator;
use InvalidArgumentException;

/** For the publisher: how processing goes, and what the browser adds where the server has no programs. */
final class VersionController
{
    public function __construct(
        private readonly Access $access,
        private readonly Processor $processor,
        private readonly BrowserSupplied $browser,
        private readonly Relocator $relocator,
        private readonly Validator $validator,
    ) {}

    public function status(Request $request, int $version): JsonResponse
    {
        $version = $this->version($request, $version);

        return new JsonResponse(self::describe($version)
            + ['wanted' => $version->status === VersionStatus::Ready ? $this->browser->wanted($version) : []]);
    }

    public function retry(Request $request, int $version): JsonResponse
    {
        $version = $this->version($request, $version);

        $done = $this->processor->retry($version);

        return new JsonResponse(self::describe($version), $done ? 200 : 409);
    }

    public function skip(Request $request, int $version): JsonResponse
    {
        $version = $this->version($request, $version);

        $done = $this->processor->skip($version);

        return new JsonResponse(self::describe($version), $done ? 200 : 409);
    }

    /** Shows readers this PDF, for example an older one again. */
    public function online(Request $request, int $version): JsonResponse
    {
        $version = $this->version($request, $version);
        abort_unless($version->status === VersionStatus::Ready, 409);
        $version->publication->putOnline($version);
        rescue(fn (): array => $this->relocator->suggest($version->publication));

        return new JsonResponse(self::describe($version));
    }

    /** With its files, for good. Not the one that readers see. */
    public function destroy(Request $request, int $version): JsonResponse
    {
        $version = $this->version($request, $version);
        abort_if($version->publication->current_version_id === $version->id, 409);
        $version->delete();

        return new JsonResponse(['deleted' => $version->id]);
    }

    public function pageCount(Request $request, int $version): JsonResponse
    {
        $version = $this->version($request, $version);
        $pages = (int) $this->validator->make($request->all(), ['pages' => 'required|integer|min:1'])->validate()['pages'];

        return $this->supplied(fn (): bool => $this->browser->pageCount($version, $pages));
    }

    public function page(Request $request, int $version, int $number): JsonResponse
    {
        $version = $this->version($request, $version);
        $input = $this->validator->make($request->all(), [
            'width' => 'required|numeric', 'height' => 'required|numeric', 'words' => 'present|array|list',
        ])->validate();

        // BrowserSupplied checks the words themselves.
        return $this->supplied(fn (): bool => $this->browser->page(
            $version, $number, (float) $input['width'], (float) $input['height'], $input['words'],
        ));
    }

    public function cover(Request $request, int $version): JsonResponse
    {
        $version = $this->version($request, $version);
        $file = $request->file('cover');
        abort_unless($file instanceof \Illuminate\Http\UploadedFile && $file->isValid(), 422);

        return $this->supplied(fn (): bool => $this->browser->cover($version, (string) $file->get()));
    }

    /** @return array<string, mixed> */
    public static function describe(Version $version): array
    {
        $publication = $version->publication;

        return [
            'id' => $version->id, 'number' => $version->number, 'status' => $version->status->value,
            'step' => $version->step?->value, 'progress' => $version->progress,
            'error' => $version->status === VersionStatus::Failed ? $version->errorMessage() : null,
            'can_skip' => $version->status === VersionStatus::Failed && $version->step?->optional() === true,
            'publication' => $publication === null ? null : PublicationController::describe($publication),
        ];
    }

    private function version(Request $request, int $id): Version
    {
        abort_if($request->user() === null, 401);
        $version = Version::query()->find($id);
        // The same answer for "not there" and "not yours".
        abort_unless($version !== null && $this->access->mayPublish($request, $version->publication), 404);

        return $version;
    }

    /** @param callable(): bool $save */
    private function supplied(callable $save): JsonResponse
    {
        try {
            return new JsonResponse(['saved' => $save()]);
        } catch (PdfRejected $e) {
            return new JsonResponse(['error' => $e->reason->value, 'message' => $e->userMessage()], 422);
        } catch (InvalidArgumentException $e) {
            return new JsonResponse(['error' => 'invalid', 'message' => $e->getMessage()], 422);
        }
    }
}
