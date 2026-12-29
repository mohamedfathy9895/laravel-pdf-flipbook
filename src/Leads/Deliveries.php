<?php

declare(strict_types=1);

namespace FlipbookKit\Leads;

use FlipbookKit\Models\Delivery;
use FlipbookKit\Models\Lead;
use FlipbookKit\Models\LeadForm;
use FlipbookKit\Models\Publication;
use Throwable;

/** Brings leads to their destinations. "flipbook:tend" does it, so that readers never wait for a slow address. */
final class Deliveries
{
    /** Seconds until the next try after each failure. After the last one it is given up. */
    public const PAUSES = [60, 300, 1800, 7200, 21600, 86400];

    /** While one run sends it, others leave it alone. */
    private const CLAIM = 300;

    /** @param list<Destination> $destinations */
    public function __construct(private readonly array $destinations) {}

    public function queue(Lead $lead, LeadForm $form): void
    {
        foreach ($this->destinations as $destination) {
            if ($destination->wants($form)) {
                $lead->deliveries()->create(['destination' => $destination->name(), 'next_at' => now()->getTimestamp()]);
            }
        }
    }

    /** @return int how many arrived */
    public function run(int $most = 100): int
    {
        $arrived = 0;
        $now = now()->getTimestamp();
        foreach (Delivery::query()->where('next_at', '<=', $now)->orderBy('next_at')->limit($most)->get() as $delivery) {
            $mine = Delivery::query()->whereKey($delivery->id)->where('next_at', $delivery->next_at)->update(['next_at' => $now + self::CLAIM]);
            if ($mine === 1) {
                $arrived += (int) $this->send($delivery);
            }
        }

        return $arrived;
    }

    /** Begins again with those that were given up. */
    public function again(Publication $publication): void
    {
        Delivery::query()->whereIn('lead_id', Lead::query()->where('publication_id', $publication->id)->select('id'))
            ->whereNull('done_at')->update(['tries' => 0, 'next_at' => now()->getTimestamp()]);
    }

    private function send(Delivery $delivery): bool
    {
        $form = $delivery->lead->publication->leadForm;
        $destination = null;
        foreach ($this->destinations as $one) {
            $destination = $one->name() === $delivery->destination ? $one : $destination;
        }
        // The publisher took it out of the form in the meantime.
        if ($form === null || $destination === null || ! $destination->wants($form)) {
            $delivery->delete();

            return false;
        }
        try {
            $destination->send($delivery, $form);
        } catch (Throwable $e) {
            $pause = self::PAUSES[$delivery->tries] ?? null;
            $delivery->update([
                'tries' => $delivery->tries + 1, 'next_at' => $pause === null ? null : now()->getTimestamp() + $pause,
                'error' => mb_substr(mb_scrub($e->getMessage()), 0, 500),
            ]);

            return false;
        }
        $delivery->update(['tries' => $delivery->tries + 1, 'next_at' => null, 'done_at' => now()->getTimestamp(), 'error' => null]);

        return true;
    }
}
