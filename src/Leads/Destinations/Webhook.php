<?php

declare(strict_types=1);

namespace FlipbookKit\Leads\Destinations;

use FlipbookKit\Leads\Destination;
use FlipbookKit\Leads\PublicAddress;
use FlipbookKit\Models\Article;
use FlipbookKit\Models\Delivery;
use FlipbookKit\Models\LeadForm;
use Illuminate\Http\Client\Factory;
use RuntimeException;

/** Sends the lead as JSON to an address of the publisher, with a signature: see docs/leads.md. */
final class Webhook implements Destination
{
    public function __construct(private readonly Factory $http, private readonly PublicAddress $addresses) {}

    public function name(): string
    {
        return 'webhook';
    }

    public function wants(LeadForm $form): bool
    {
        return $form->webhook_url !== null;
    }

    public function send(Delivery $delivery, LeadForm $form): void
    {
        $lead = $delivery->lead;
        $article = $lead->article_id === null ? null : Article::query()->find($lead->article_id);
        $body = json_encode([
            'id' => $delivery->id, 'type' => 'lead.captured', 'created_at' => $lead->created_at->utc()->format('Y-m-d\TH:i:s\Z'),
            'publication' => ['id' => $lead->publication_id, 'title' => $lead->publication->title, 'url' => $lead->publication->url()],
            'article' => $article === null ? null : ['id' => $article->id, 'title' => $article->title],
            'lead' => $lead->only(['id', 'email', 'name', 'company', 'phone', 'question', 'answer', 'consent', 'page', 'language']) + ['named_in_statistics' => $lead->tracking !== null],
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $time = now()->getTimestamp();
        $answer = $this->http->timeout(10)->connectTimeout(5)
            // Straight to the address that was checked, and nowhere else.
            ->withOptions(['allow_redirects' => false, 'proxy' => '', 'curl' => $this->addresses->pinned((string) $form->webhook_url)])
            ->withHeaders(['X-Flipbook-Signature' => "t=$time,v1=".self::sign($body, $time, (string) $form->webhook_secret), 'User-Agent' => 'laravel-pdf-flipbook'])
            ->withBody($body, 'application/json')->post((string) $form->webhook_url);
        if (! $answer->successful()) {
            throw new RuntimeException("The address answered with {$answer->status()}.");
        }
    }

    public static function sign(string $body, int $time, #[\SensitiveParameter] string $secret): string
    {
        return hash_hmac('sha256', "$time.$body", $secret);
    }
}
