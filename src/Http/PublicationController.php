<?php

declare(strict_types=1);

namespace FlipbookKit\Http;

use Carbon\CarbonImmutable;
use FlipbookKit\Models\Publication;
use FlipbookKit\Models\PublicationState;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Factory as Validator;
use Illuminate\Validation\Rule;

/** For the publisher: who may read a publication, and from when. */
final class PublicationController
{
    public function __construct(private readonly Access $access, private readonly Validator $validator) {}

    public function show(Request $request, int $publication): JsonResponse
    {
        return new JsonResponse(self::describe($this->publication($request, $publication)));
    }

    /** Changes only what is given. */
    public function update(Request $request, int $publication): JsonResponse
    {
        $publication = $this->publication($request, $publication);
        $scheduled = $request->input('state') === PublicationState::Scheduled->value;
        $input = $this->validator->make($request->all(), [
            'title' => 'sometimes|required|string|max:255',
            'direction' => 'sometimes|required|in:ltr,rtl',
            'state' => ['sometimes', 'required', Rule::enum(PublicationState::class)],
            // With its time zone, because the publisher may live in another one than the server.
            'published_at' => ['bail', 'nullable', 'required_if:state,scheduled', 'prohibited_unless:state,scheduled,published',
                'string', 'regex:/T.+(Z|[+-]\d{2}:\d{2})$/D', 'date', 'after_or_equal:1970-01-01T00:00:00Z', $scheduled ? 'after:now' : 'before_or_equal:now'],
            // Empty takes the password away. PHP looks at the first 72 bytes only.
            'password' => ['bail', 'nullable', 'string', 'min:6', 'not_regex:/\x00/', static function (string $name, string $value, callable $fail): void {
                if (strlen($value) > 72) {
                    $fail('validation.max.string')->translate(['max' => 72]);
                }
            }],
        ])->validate();

        $publication->fill(array_intersect_key($input, ['title' => 1, 'direction' => 1]));
        if (isset($input['state'])) {
            $at = isset($input['published_at']) ? CarbonImmutable::parse($input['published_at']) : null;
            match (PublicationState::from($input['state'])) {
                PublicationState::Draft => $publication->state = PublicationState::Draft,
                PublicationState::Private => $publication->state = PublicationState::Private,
                PublicationState::Scheduled, PublicationState::Published => $publication->publish($at),
            };
        }
        if (array_key_exists('password', $input)) {
            $publication->protectWith(trim((string) $input['password']) === '' ? null : $input['password']);
        }
        $publication->save();

        return new JsonResponse(self::describe($publication));
    }

    /** @return array<string, mixed> */
    public static function describe(Publication $publication): array
    {
        return [
            'id' => $publication->id, 'slug' => $publication->slug, 'title' => $publication->title,
            'direction' => $publication->direction, 'state' => $publication->stateNow()->value,
            'published_at' => $publication->published_at === null ? null
                : CarbonImmutable::createFromTimestampUTC($publication->published_at)->toIso8601ZuluString(),
            'has_password' => $publication->password_hash !== null,
            'url' => route('flipbook.read', $publication->slug),
        ];
    }

    private function publication(Request $request, int $id): Publication
    {
        abort_if($request->user() === null, 401);
        $publication = Publication::query()->find($id);
        // The same answer for "not there" and "not yours".
        abort_unless($publication !== null && $this->access->mayPublish($request, $publication), 404);

        return $publication;
    }
}
