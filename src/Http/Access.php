<?php

declare(strict_types=1);

namespace FlipbookKit\Http;

use FlipbookKit\Models\Publication;
use FlipbookKit\Models\Version;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Http\Request;

/** The only place that decides who may publish and who may read. */
final class Access
{
    /** The gate for publishers. It gets the publication, or null for a new one. */
    public const PUBLISH = 'publish-flipbooks';

    public function __construct(private readonly Gate $gate) {}

    public function mayPublish(Request $request, ?Publication $publication): bool
    {
        $user = $request->user();

        return $user !== null && $this->gate->forUser($user)->allows(self::PUBLISH, [$publication]);
    }

    /** Readers get the version that is online. Others are for the publisher only. */
    public function mayRead(Request $request, Version $version): bool
    {
        $publication = $version->publication;

        return $publication !== null
            && ($publication->current_version_id === $version->id || $this->mayPublish($request, $publication));
    }

    /** The name under which uploads of the signed-in person are kept. */
    public function owner(Request $request): string
    {
        $user = $request->user();
        abort_if($user === null, 401);
        $type = method_exists($user, 'getMorphClass') ? $user->getMorphClass() : $user::class;

        return $type.':'.$user->getAuthIdentifier();
    }
}
