<?php

declare(strict_types=1);

namespace FlipbookKit\Leads;

use FlipbookKit\Models\Delivery;
use FlipbookKit\Models\LeadForm;

/** Somewhere that leads are sent to. To add one, write a class like those in Destinations and list it in config/flipbook.php. */
interface Destination
{
    /** At most 40 letters, and always the same. */
    public function name(): string;

    public function wants(LeadForm $form): bool;

    /** Throws when it did not arrive; it is then tried again later. The same delivery may arrive twice. */
    public function send(Delivery $delivery, LeadForm $form): void;
}
