<?php

declare(strict_types=1);

namespace FlipbookKit\Uploads;

use FlipbookKit\Limits\PdfInspector;
use FlipbookKit\Limits\PdfRejected;
use FlipbookKit\Limits\Rejection;
use FlipbookKit\Models\Publication;
use FlipbookKit\Models\PublicationState;
use FlipbookKit\Models\Upload;
use FlipbookKit\Models\Version;
use FlipbookKit\Processing\Processor;
use FlipbookKit\Processing\WorkFolder;
use Illuminate\Contracts\Filesystem\Factory;
use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * Receives PDFs in parts, in any order. Every call can be repeated: a browser
 * that got no answer simply asks again.
 */
final class Uploads
{
    /** Longer than putting the parts together can take. */
    private const FINISH_SECONDS = 600;

    public function __construct(
        private readonly Factory $disks,
        private readonly PdfInspector $inspector,
        private readonly Processor $processor,
        private readonly string $disk,
        private readonly int $partBytes,
        private readonly int $keepSeconds,
    ) {}

    /**
     * Begins an upload, or finds the one that was interrupted.
     *
     * @param  string  $file  tells files apart, such as the name, size and date together
     * @param  int|null  $partBytes  ask for smaller parts than the server would choose
     * @param  PublicationState  $state  of a new publication
     *
     * @throws PdfRejected
     */
    public function start(
        string $owner, string $file, int $bytes, string $title,
        string $direction = 'ltr', ?Publication $publication = null, ?int $partBytes = null,
        PublicationState $state = PublicationState::Draft,
    ): Upload {
        if ($bytes < 1) {
            throw new PdfRejected(Rejection::Empty);
        }
        $this->inspector->checkSize($bytes);
        $this->clean(5);

        $size = PartSize::choose($this->partBytes, $partBytes);
        $fingerprint = sha1(json_encode([$owner, $file, $bytes, $publication?->id], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
        $found = Upload::query()->where('fingerprint', $fingerprint)->whereNull('version_id')
            ->where('expires_at', '>=', $this->now())->latest('id')->first();
        if ($found !== null && ($found->part_bytes <= $size || $this->isClaimed($found))) {
            $found->update(['title' => $title, 'direction' => $direction, 'state' => $state, 'expires_at' => $this->now() + $this->keepSeconds]);

            return $found;
        }
        if ($found !== null) {
            // Its parts have become too large for this server.
            $this->cancel($found);
        }

        return Upload::query()->create([
            'token' => bin2hex(random_bytes(20)), 'owner' => $owner, 'fingerprint' => $fingerprint,
            'title' => $title, 'direction' => $direction, 'state' => $state, 'publication_id' => $publication?->id,
            'bytes' => $bytes, 'part_bytes' => $size, 'disk' => $this->disk, 'expires_at' => $this->now() + $this->keepSeconds,
        ]);
    }

    /** Null when there is no such upload, or when it belongs to someone else. */
    public function find(string $owner, string $token): ?Upload
    {
        $upload = Upload::query()->where('token', $token)->first();
        // Compared here because MySQL would not tell "a" from "A".
        if ($upload === null || $upload->owner !== $owner || $upload->token !== $token) {
            return null;
        }

        return $upload->version_id === null && $upload->expires_at < $this->now() && ! $this->isClaimed($upload) ? null : $upload;
    }

    /**
     * Saves one part. Numbers start at 0.
     *
     * @throws UploadRefused|PdfRejected
     */
    public function receive(Upload $upload, int $number, string $file, string $sha256): void
    {
        if ($number < 0 || $number >= $upload->partCount()) {
            throw new InvalidArgumentException('There is no such part.');
        }
        if ($upload->version_id !== null || $upload->parts()->where('number', $number)->exists()) {
            return;
        }
        $this->inspector->checkSize($upload->bytes);
        if (filesize($file) !== $upload->sizeOf($number) || ! hash_equals((string) hash_file('sha256', $file), strtolower($sha256))) {
            throw new UploadRefused(Refusal::PartDamaged);
        }
        if ($number === 0 && ! $this->inspector->looksLikePdf($file)) {
            $this->cancel($upload);
            throw new PdfRejected(Rejection::NotAPdf);
        }

        $disk = $this->disks->disk($upload->disk);
        // A new name each time, so that two requests never write to one file.
        $path = $upload->folder()."/$number-".bin2hex(random_bytes(6)).'.part';
        $stream = fopen($file, 'rb');
        try {
            if ($stream === false || $disk->put($path, $stream) === false) {
                throw new RuntimeException("Cannot be written to the disk: $path");
            }
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
        try {
            $added = $upload->getConnection()->table('flipbook_upload_parts')
                ->insertOrIgnore(['upload_id' => $upload->id, 'number' => $number, 'path' => $path]);
        } catch (Throwable $e) {
            $disk->delete($path);
            throw $e;
        }
        if ($added === 0) {
            $disk->delete($path);
        }
        Upload::query()->whereKey($upload->id)->update(['expires_at' => $this->now() + $this->keepSeconds]);
    }

    /**
     * Puts the parts together and hands the PDF over for processing. Called
     * again for a complete upload, it returns the same version.
     *
     * @param  string  $sha256  of the whole file
     *
     * @throws UploadRefused|PdfRejected
     */
    public function finish(Upload $upload, string $sha256): Version
    {
        $claim = bin2hex(random_bytes(16));
        $claimed = $this->free(Upload::query()->whereKey($upload->id))->whereNull('version_id')
            ->update(['claim' => $claim, 'claimed_until' => $this->now() + self::FINISH_SECONDS]);
        if ($claimed !== 1) {
            $done = $upload->refresh()->version_id;

            return $done === null ? throw new UploadRefused(Refusal::Busy)
                : Version::query()->find($done) ?? throw new UploadRefused(Refusal::PublicationGone);
        }

        $disk = $this->disks->disk($name = (string) config('flipbook.storage.disk'));
        $path = ltrim(trim((string) config('flipbook.storage.folder'), '/')."/originals/{$upload->token}.pdf", '/');
        $stored = false;
        $folder = new WorkFolder;
        try {
            $this->inspector->checkSize($upload->bytes);
            $this->join($upload, $file = $folder->path('upload.pdf'), $sha256);
            $stored = true;
            $folder->save($disk, $file, $path);
            $version = $upload->getConnection()->transaction(fn (): Version => $this->publish($upload, $claim, $name, $path), 5);
        } catch (Throwable $e) {
            // Nothing of ours to undo when another request took over meanwhile.
            $mine = Upload::query()->whereKey($upload->id)->where('claim', $claim)
                ->update(['claim' => null, 'claimed_until' => null]) === 1;
            if ($mine && $stored) {
                rescue(fn () => $disk->delete($path));
            }
            if ($mine && $e instanceof UploadRefused && $e->reason !== Refusal::Incomplete) {
                $this->cancel($upload);
            }
            throw $e;
        } finally {
            $folder->remove();
        }
        // The upload is complete, whatever happens to its parts now.
        rescue(fn () => $this->removeParts($upload));

        return $version;
    }

    /** Forgets an upload and removes its parts. False while it is being finished. */
    public function cancel(Upload $upload): bool
    {
        $claim = bin2hex(random_bytes(16));
        if ($this->free(Upload::query()->whereKey($upload->id))
            ->update(['claim' => $claim, 'claimed_until' => $this->now() + self::FINISH_SECONDS]) !== 1) {
            return false;
        }
        // The files first: without the row nobody would find them again.
        $this->removeParts($upload);
        Upload::query()->whereKey($upload->id)->delete();

        return true;
    }

    /** Removes uploads that were given up. Returns how many. */
    public function clean(int $limit = PHP_INT_MAX): int
    {
        $count = 0;
        $old = $this->free(Upload::query()->where('expires_at', '<', $this->now()))->orderBy('id')->limit($limit)->get();
        foreach ($old as $upload) {
            // One disk that does not answer must not keep the others from being cleaned.
            $count += (int) rescue(fn (): bool => $this->cancel($upload), false);
        }

        return $count;
    }

    private function join(Upload $upload, string $target, string $sha256): void
    {
        $paths = $upload->parts()->orderBy('number')->pluck('path');
        if ($paths->count() !== $upload->partCount()) {
            throw new UploadRefused(Refusal::Incomplete);
        }
        $disk = $this->disks->disk($upload->disk);
        $hash = hash_init('sha256');
        $to = fopen($target, 'wb');
        try {
            foreach ($paths as $path) {
                $from = $disk->readStream($path);
                if ($to === false || ! is_resource($from)) {
                    throw new RuntimeException("Cannot be read from the disk: $path");
                }
                while (! feof($from)) {
                    $data = (string) fread($from, 1024 * 1024);
                    hash_update($hash, $data);
                    if (fwrite($to, $data) !== strlen($data)) {
                        throw new RuntimeException('The temporary folder is full.');
                    }
                }
                fclose($from);
            }
        } finally {
            if (is_resource($to)) {
                fclose($to);
            }
        }
        if (! hash_equals(hash_final($hash), strtolower($sha256))) {
            throw new UploadRefused(Refusal::FileDamaged);
        }
    }

    private function publish(Upload $upload, string $claim, string $disk, string $path): Version
    {
        if (! Upload::query()->whereKey($upload->id)->where('claim', $claim)->lockForUpdate()->exists()) {
            throw new UploadRefused(Refusal::Busy);
        }
        $publication = $upload->publication_id === null
            ? Publication::query()->create(['title' => $upload->title, 'direction' => $upload->direction, 'state' => $upload->state])
            : Publication::query()->lockForUpdate()->find($upload->publication_id) ?? throw new UploadRefused(Refusal::PublicationGone);
        $version = $publication->versions()->create([
            'number' => (int) $publication->versions()->max('number') + 1,
            'disk' => $disk, 'original_path' => $path, 'original_bytes' => $upload->bytes,
        ]);
        Upload::query()->whereKey($upload->id)->update(['version_id' => $version->id, 'claim' => null, 'claimed_until' => null]);
        $this->processor->submit($version);

        return $version;
    }

    private function removeParts(Upload $upload): void
    {
        if (! $this->disks->disk($upload->disk)->deleteDirectory($upload->folder())) {
            throw new RuntimeException('The parts of an upload could not be removed: '.$upload->folder());
        }
        $upload->parts()->delete();
    }

    /**
     * @param  Builder<Upload>  $query
     * @return Builder<Upload>
     */
    private function free(Builder $query): Builder
    {
        return $query->where(fn (Builder $q) => $q->whereNull('claimed_until')->orWhere('claimed_until', '<', $this->now()));
    }

    private function isClaimed(Upload $upload): bool
    {
        return $upload->claimed_until !== null && $upload->claimed_until >= $this->now();
    }

    private function now(): int
    {
        return now()->getTimestamp();
    }
}
