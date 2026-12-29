<?php

declare(strict_types=1);

namespace FlipbookKit\Leads\Destinations;

use FlipbookKit\Leads\Destination;
use FlipbookKit\Models\Delivery;
use FlipbookKit\Models\LeadForm;
use Illuminate\Contracts\Mail\Factory;
use Illuminate\Mail\Message;

/** An email to the publisher, sent as the site sends its others. */
final class Mail implements Destination
{
    public function __construct(private readonly Factory $mail) {}

    public function name(): string
    {
        return 'mail';
    }

    public function wants(LeadForm $form): bool
    {
        return $form->mail_to !== null;
    }

    public function send(Delivery $delivery, LeadForm $form): void
    {
        $lead = $delivery->lead;
        $lines = [__('flipbook::pages.leads.mail.about', ['title' => $lead->publication->title]), ''];
        foreach (['email', 'name', 'company', 'phone'] as $field) {
            if ($lead->$field !== null) {
                $lines[] = __("flipbook::pages.leads.fields.$field").': '.$lead->$field;
            }
        }
        if ($lead->answer !== null) {
            $lines[] = $lead->question.': '.$lead->answer;
        }
        array_push($lines, __('flipbook::pages.leads.fields.consent').': '.($lead->consent ?? __('flipbook::pages.leads.no')), '', route('flipbook.publications.leads', $lead->publication_id));
        $this->mail->mailer()->raw(implode("\n", $lines), static function (Message $message) use ($lead, $form): void {
            $message->to((string) $form->mail_to)->replyTo($lead->email)->subject((string) __('flipbook::pages.leads.mail.subject', ['title' => $lead->publication->title]));
        });
    }
}
