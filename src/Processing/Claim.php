<?php

declare(strict_types=1);

namespace FlipbookKit\Processing;

use FlipbookKit\Models\Version;
use FlipbookKit\Models\VersionStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Expression;

/**
 * The right to work on a version. Only one process can hold it. It runs out by
 * itself, so that a version is picked up again after a crash.
 */
final class Claim
{
    private int $renewed;

    private function __construct(
        private readonly Version $version,
        private readonly string $token,
        private readonly int $seconds,
    ) {
        $this->renewed = now()->getTimestamp();
    }

    /** Takes the version and reloads it, or returns null when it is not free. */
    public static function take(Version $version, int $seconds): ?self
    {
        $token = bin2hex(random_bytes(16));
        $taken = self::free()->whereKey($version->id)->update([
            'status' => VersionStatus::Processing->value,
            'claim' => $token,
            'claimed_until' => now()->getTimestamp() + $seconds,
            'attempts' => new Expression('attempts + 1'),
        ]);
        if ($taken !== 1) {
            return null;
        }
        $version->refresh();

        return new self($version, $token, $seconds);
    }

    /** @return Builder<Version> versions that wait for someone to work on them */
    public static function free(): Builder
    {
        return Version::query()
            ->whereIn('status', [VersionStatus::Pending->value, VersionStatus::Processing->value])
            ->where(fn (Builder $q) => $q->whereNull('claimed_until')->orWhere('claimed_until', '<', now()->getTimestamp()));
    }

    /** Shows progress and keeps the claim alive. Cheap enough to call for every page. */
    public function progress(int $percent): void
    {
        $now = now()->getTimestamp();
        if ($now - $this->renewed >= 2) {
            $this->renewed = $now;
            $this->write(['progress' => $percent, 'claimed_until' => $now + $this->seconds]);
        }
    }

    /**
     * Saves the result of a step and gives the version free.
     *
     * @param  array<string, mixed>  $changes
     */
    public function release(array $changes): void
    {
        $this->write($changes + ['claim' => null, 'claimed_until' => null]);
    }

    /** @param array<string, mixed> $changes */
    private function write(array $changes): void
    {
        $this->version->forceFill($changes);
        $mine = fn (): Builder => Version::query()->whereKey($this->version->id)
            ->where('claim', $this->token)->where('status', VersionStatus::Processing->value);
        // MySQL counts only rows whose values changed, so 0 needs a second look.
        if ($mine()->update($this->version->getDirty()) === 0 && ! $mine()->exists()) {
            throw new ClaimLost('The version is no longer ours.');
        }
        $this->version->syncOriginal();
    }
}
