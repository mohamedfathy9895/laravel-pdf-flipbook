<?php

declare(strict_types=1);

namespace FlipbookKit\Http;

use FlipbookKit\Models\Publication;
use FlipbookKit\Models\PublicationState;
use FlipbookKit\Models\Version;
use FlipbookKit\Models\VersionStatus;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Http\Request;

/** The only place that decides who may publish and who may read. */
final class Access
{
    /** The gate for publishers. It gets the publication, or null for a new one. */
    public const PUBLISH = 'publish-flipbooks';

    /** The gate for readers of private publications. It gets the publication. */
    public const READ_PRIVATE = 'read-private-flipbooks';

    public function __construct(private readonly Gate $gate, private readonly Passwords $passwords, private readonly Passes $passes) {}

    public function mayPublish(Request $request, ?Publication $publication): bool
    {
        $user = $request->user();

        return $user !== null && $this->gate->forUser($user)->allows(self::PUBLISH, [$publication]);
    }

    /** Readers get the version that is online. Everything else is for the publisher only. */
    public function mayRead(Request $request, Version $version): bool
    {
        $publication = $version->publication;
        if ($publication === null) {
            return false;
        }

        return ($publication->current_version_id === $version->id && $this->isOpen($request, $publication)
                && ($publication->password_hash === null || $this->passwords->known($request, $publication)))
            || $this->mayPublish($request, $publication);
    }

    /** Whether the password is all that keeps this person from reading. */
    public function needsPassword(Request $request, Version $version): bool
    {
        return $version->publication?->password_hash !== null && ! $this->mayRead($request, $version)
            && $version->publication->current_version_id === $version->id && $this->isOpen($request, $version->publication);
    }

    /** Whether this person may read the publication as it is online. */
    public function mayReadNow(Request $request, Publication $publication): bool
    {
        return $publication->currentVersion !== null && $this->mayRead($request, $publication->currentVersion);
    }

    /** For requests of readers, which name the version that they have open. */
    public function version(Request $request, int $id): Version
    {
        $version = Version::query()->find($id);
        abort_if($version === null, 404);
        if (! $this->mayRead($request, $version)) {
            // Somebody who has the publication open is told that there is a new PDF.
            abort($version->publication !== null && $version->status === VersionStatus::Ready
                && $this->mayReadNow($request, $version->publication) ? 410 : 404);
        }

        return $version;
    }

    /**
     * The last page that this person may see before sending the form of the
     * publication, or null for all of them. Everything that gives readers
     * something of a page has to ask this.
     */
    public function pages(Request $request, Version $version): ?int
    {
        $publication = $version->publication;
        $free = $publication->leadForm?->freePages();
        if ($free === null || ($version->page_count !== null && $free >= $version->page_count)
            || $this->passes->lead($request, $publication) !== null || $this->mayPublish($request, $publication)) {
            return null;
        }

        // Without a PDF of these pages alone, they cannot be shown without the others.
        return $free > 0 && $version->preview_path !== null && $version->preview_pages === $free ? $free : 0;
    }

    public function maySeePage(Request $request, Version $version, int $page): bool
    {
        $last = $this->pages($request, $version);

        return $last === null || $page <= $last;
    }

    /** For the pages and requests of publishers. People who are not signed in are led to the page for that. */
    public function published(Request $request, int $id): Publication
    {
        if ($request->user() === null) {
            throw new AuthenticationException;
        }
        $publication = Publication::query()->find($id);
        // The same answer for "not there" and "not yours".
        abort_unless($publication !== null && $this->mayPublish($request, $publication), 404);

        return $publication;
    }

    /** The name under which uploads of the signed-in person are kept. */
    public function owner(Request $request): string
    {
        $user = $request->user();
        abort_if($user === null, 401);
        $type = method_exists($user, 'getMorphClass') ? $user->getMorphClass() : $user::class;

        return $type.':'.$user->getAuthIdentifier();
    }

    /** Whether this person may read it now, apart from its password. */
    private function isOpen(Request $request, Publication $publication): bool
    {
        return match ($publication->stateNow()) {
            PublicationState::Published => true,
            // The site may also let in people who are not signed in, such as a school by its IP address.
            PublicationState::Private => $this->gate->forUser($request->user())->allows(self::READ_PRIVATE, [$publication]),
            PublicationState::Draft, PublicationState::Scheduled => false,
        };
    }
}
