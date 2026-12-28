<?php

declare(strict_types=1);

namespace FlipbookKit\Http;

use FlipbookKit\Limits\PdfRejected;
use FlipbookKit\Models\Hotspot;
use FlipbookKit\Models\Publication;
use FlipbookKit\Models\PublicationState;
use FlipbookKit\Models\Upload;
use FlipbookKit\Uploads\Refusal;
use FlipbookKit\Uploads\UploadRefused;
use FlipbookKit\Uploads\Uploads;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Factory as Validator;

/** What resources/js/uploader.js talks to. */
final class UploadController
{
    public function __construct(
        private readonly Uploads $uploads,
        private readonly Access $access,
        private readonly Validator $validator,
    ) {}

    public function start(Request $request): JsonResponse
    {
        $input = $this->validator->make($request->all(), [
            'name' => 'required|string|max:255',
            'bytes' => 'required|integer|min:0',
            'modified' => 'nullable|integer',
            'title' => 'nullable|string|max:255',
            'direction' => 'nullable|in:ltr,rtl',
            'state' => 'nullable|in:draft,published,private',
            'publication' => 'nullable|integer',
            // The place of a video: see HotspotController.
            'video' => 'nullable|integer',
            'part_bytes' => 'nullable|integer|min:1',
        ])->validate();
        $publication = null;
        $hotspot = isset($input['video']) ? Hotspot::query()->find($input['video']) ?? abort(404) : null;
        if ($hotspot !== null) {
            $publication = $hotspot->version->publication;
        } elseif (isset($input['publication'])) {
            $publication = Publication::query()->find($input['publication']);
        }
        abort_unless($this->access->mayPublish($request, $publication), $request->user() === null ? 401 : 403);
        abort_if(isset($input['publication']) && $publication === null, 404);

        return $this->answer(fn (): JsonResponse => $this->show($this->uploads->start(
            $this->access->owner($request),
            json_encode([$input['name'], $input['modified'] ?? null], JSON_THROW_ON_ERROR),
            (int) $input['bytes'],
            $input['title'] ?? (pathinfo($input['name'], PATHINFO_FILENAME) ?: $input['name']),
            $input['direction'] ?? 'ltr',
            $publication,
            isset($input['part_bytes']) ? (int) $input['part_bytes'] : null,
            PublicationState::from($input['state'] ?? 'draft'),
            $hotspot,
        )));
    }

    public function status(Request $request, string $token): JsonResponse
    {
        return $this->show($this->upload($request, $token));
    }

    public function part(Request $request, string $token, int $number): JsonResponse
    {
        $upload = $this->upload($request, $token);

        return $this->answer(function () use ($request, $upload, $number): JsonResponse {
            abort_if($number >= $upload->partCount(), 404);
            $file = $request->file('part');
            if (! $file instanceof UploadedFile || ! $file->isValid()) {
                throw new UploadRefused($file instanceof UploadedFile && in_array($file->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
                    ? Refusal::PartTooLarge : Refusal::PartDamaged);
            }
            $this->uploads->receive($upload, $number, $file->getPathname(), $this->checksum($request));

            return new JsonResponse(['received' => $number]);
        });
    }

    public function finish(Request $request, string $token): JsonResponse
    {
        $upload = $this->upload($request, $token);
        // Putting a large file together may take longer than a page may; and a
        // proxy that gives up waiting must not stop it.
        ignore_user_abort(true);
        if (function_exists('set_time_limit')) {
            @set_time_limit(0);
        }

        return $this->answer(function () use ($request, $upload): JsonResponse {
            $result = $this->uploads->finish($upload, $this->checksum($request));

            return new JsonResponse($result instanceof Hotspot ? ['video' => HotspotController::describe($result)]
                : ['version' => VersionController::describe($result)], 201);
        });
    }

    public function cancel(Request $request, string $token): JsonResponse
    {
        $upload = $this->upload($request, $token);

        return $this->answer(fn (): JsonResponse => $this->uploads->cancel($upload)
            ? new JsonResponse(status: 204) : throw new UploadRefused(Refusal::Busy));
    }

    private function upload(Request $request, string $token): Upload
    {
        $upload = $this->uploads->find($this->access->owner($request), $token) ?? abort(404);
        $publication = $upload->publication_id === null ? null : Publication::query()->find($upload->publication_id);
        // The right to publish may have been taken away since the upload began.
        abort_unless($this->access->mayPublish($request, $publication), 403);

        return $upload;
    }

    private function checksum(Request $request): string
    {
        return $this->validator->make($request->all(), ['sha256' => ['required', 'string', 'regex:/^[0-9a-f]{64}$/iD']])->validate()['sha256'];
    }

    private function show(Upload $upload): JsonResponse
    {
        return new JsonResponse([
            'id' => $upload->token, 'bytes' => $upload->bytes, 'part_bytes' => $upload->part_bytes,
            'received' => $upload->received(), 'complete' => $upload->version_id !== null,
        ]);
    }

    /** @param callable(): JsonResponse $work */
    private function answer(callable $work): JsonResponse
    {
        try {
            return $work();
        } catch (UploadRefused $e) {
            return new JsonResponse(['error' => $e->reason->value, 'message' => $e->userMessage()], $e->reason->status());
        } catch (PdfRejected $e) {
            return new JsonResponse(['error' => $e->reason->value, 'message' => $e->userMessage()], 422);
        }
    }
}
