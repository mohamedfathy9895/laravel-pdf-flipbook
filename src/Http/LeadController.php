<?php

declare(strict_types=1);

namespace FlipbookKit\Http;

use FlipbookKit\Events\LeadCaptured;
use FlipbookKit\Leads\Deliveries;
use FlipbookKit\Leads\PublicAddress;
use FlipbookKit\Models\Delivery;
use FlipbookKit\Models\Lead;
use FlipbookKit\Models\LeadForm;
use FlipbookKit\Models\Publication;
use FlipbookKit\Processing\FreePages;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Factory as Validator;
use Illuminate\Validation\Rule;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The form of a publication: its answers from readers, and what publishers do with them. */
final class LeadController
{
    private const PER_PAGE = 50;

    /** People do not see this field. Programs that fill in everything do. */
    public const TRAP = 'more_about_you';

    public function __construct(private readonly Access $access, private readonly Validator $validator) {}

    /** For readers. */
    public function create(Request $request, Passes $passes, Deliveries $deliveries, Embedding $embedding, int $publication): JsonResponse
    {
        $embedding->speak($request);
        $publication = Publication::query()->find($publication);
        abort_unless($publication !== null && $this->access->mayReadNow($request, $publication), 404);
        $form = $publication->leadForm;
        abort_unless($form?->active === true, 404);
        $rules = ['email' => 'required|string|email:rfc|max:255', 'answer' => 'nullable|string|max:2000', self::TRAP => 'prohibited',
            'consent' => $form->consent !== null && $form->consent_required ? 'accepted' : 'nullable|boolean', 'tracking' => 'nullable|boolean',
            'page' => 'nullable|integer|min:1|max:1000000', 'article' => 'nullable|integer'];
        foreach (LeadForm::FIELDS as $field) {
            $rules[$field] = ($this->asked($form, $field) === 'required' ? 'required' : 'nullable').'|string|max:'.($field === 'phone' ? 50 : 255);
        }
        $input = $this->validator->make($request->all(), $rules, [], array_map(strval(...), (array) __('flipbook::pages.leads.fields')))->validate();
        $lead = $publication->leads()->create([
            'email' => $input['email'], 'language' => app()->getLocale(), 'page' => $input['page'] ?? null,
            'article_id' => isset($input['article']) ? $publication->articles()->find((int) $input['article'])?->id : null,
            'question' => $form->question, 'answer' => $form->question === null ? null : $input['answer'] ?? null,
            'consent' => $form->consent !== null && filter_var($input['consent'] ?? false, FILTER_VALIDATE_BOOLEAN) ? $form->consent : null,
            'tracking' => $form->tracking && filter_var($input['tracking'] ?? false, FILTER_VALIDATE_BOOLEAN) ? (string) __('flipbook::pages.leads.tracking_text') : null,
        ] + array_combine(LeadForm::FIELDS, array_map(fn (string $field): ?string => $this->asked($form, $field) === 'off' ? null : $input[$field] ?? null, LeadForm::FIELDS)));
        $lead->setRelation('publication', $publication);
        $deliveries->queue($lead, $form);
        event(new LeadCaptured($lead));
        $pass = $passes->make($lead);
        $answer = new JsonResponse(['pass' => $pass], 200, ['Cache-Control' => 'no-store, private']);
        $answer->headers->setCookie($passes->cookie($request, $lead, $pass));

        return $answer;
    }

    public function index(Request $request, Assets $assets, Factory $views, FreePages $pages, int $publication): View
    {
        $publication = $this->access->published($request, $publication);
        $form = $publication->leadForm ?? new LeadForm;
        $before = $request->integer('before');
        $found = $publication->leads()->when($before > 0, static fn ($query) => $query->where('id', '<', $before))->with('deliveries')->orderByDesc('id')->limit(self::PER_PAGE + 1)->get();
        $version = $publication->currentVersion;
        $free = $form->freePages();

        return $views->make('flipbook::leads', [
            'assets' => $assets, 'publication' => $publication, 'form' => $form,
            'leads' => $found->take(self::PER_PAGE), 'count' => $publication->leads()->count(),
            'older' => $found->count() > self::PER_PAGE ? $found[self::PER_PAGE - 1]->id : null, 'newest' => $before > 0,
            'failed' => $this->undelivered($publication)->whereNull('next_at')->count(), 'waiting' => $this->undelivered($publication)->whereNotNull('next_at')->count(),
            'error' => $this->undelivered($publication)->whereNotNull('error')->latest('id')->value('error'),
            // Why the form comes earlier than the publisher wants.
            'notice' => $free === null || $free < 1 || $version === null || $version->page_count <= $free || $version->preview_pages === $free ? null
                : ($pages->available() ? 'preparing' : 'no_program'),
        ]);
    }

    /** Saves the settings of the form. */
    public function update(Request $request, PublicAddress $addresses, int $publication): RedirectResponse
    {
        $publication = $this->access->published($request, $publication);
        $input = $this->validator->make($request->all(), [
            'place' => ['required', Rule::in(LeadForm::PLACES)], 'free_pages' => 'required_if:place,page|nullable|integer|min:1|max:100000',
            'title' => 'nullable|string|max:255', 'text' => 'nullable|string|max:2000', 'button' => 'nullable|string|max:100',
            'ask' => 'required|array:'.implode(',', LeadForm::FIELDS), 'ask.*' => 'in:off,optional,required', 'question' => 'nullable|string|max:255',
            'consent' => 'nullable|required_if_accepted:consent_required|string|max:2000', 'privacy_url' => 'nullable|url:http,https|max:1000',
            'mail_to' => 'nullable|email:rfc|max:255',
            'webhook_url' => ['nullable', 'url:http,https', 'max:1000', static function (string $name, mixed $url, callable $fail) use ($addresses): void {
                try {
                    $addresses->pinned((string) $url);
                } catch (RuntimeException) {
                    $fail(__('flipbook::pages.leads.webhook_wrong'));
                }
            }],
        ], [], array_map(strval(...), (array) __('flipbook::pages.leads.labels')))->validate();
        $form = $publication->leadForm ?? $publication->leadForm()->make();
        foreach (['active', 'required', 'consent_required', 'tracking'] as $box) {
            $form->$box = $request->boolean($box);
        }
        $form->fill(array_diff_key($input, ['free_pages' => 1]) + ['free_pages' => (int) ($input['free_pages'] ?? $form->free_pages)]);
        if ($form->webhook_url !== null) {
            $form->webhook_secret ??= bin2hex(random_bytes(24));
        }
        $form->save();

        return $this->back($publication, true);
    }

    public function export(Request $request, int $publication): StreamedResponse
    {
        $publication = $this->access->published($request, $publication);
        $fields = ['email', 'name', 'company', 'phone', 'question', 'answer', 'consent', 'tracking', 'page', 'language'];
        $titles = $publication->articles()->pluck('title', 'id')->all();
        $rows = static function () use ($publication, $fields, $titles): iterable {
            yield ['date', 'article', ...$fields];
            foreach ($publication->leads()->lazyById(500) as $lead) {
                yield [$lead->created_at->utc()->format('Y-m-d H:i:s').' UTC', $titles[$lead->article_id] ?? null, ...array_values(array_map(static fn (string $field) => $lead->$field, $fields))];
            }
        };

        return Csv::response("$publication->slug-leads.csv", $rows());
    }

    /** Deletes everything about one person who asks for it. */
    public function destroy(Request $request, int $lead): RedirectResponse
    {
        $lead = Lead::query()->find($lead);
        $publication = $this->access->published($request, $lead->publication_id ?? 0);
        $lead->delete();

        return $this->back($publication);
    }

    /** Tries again to send what was given up. */
    public function retry(Request $request, Deliveries $deliveries, int $publication): RedirectResponse
    {
        $publication = $this->access->published($request, $publication);
        $deliveries->again($publication);

        return $this->back($publication);
    }

    /**
     * For the viewer: see docs/viewer.md.
     *
     * @return array<string, mixed>
     */
    public static function describe(LeadForm $form, int $pages): array
    {
        $fields = [['name' => 'email', 'type' => 'email', 'label' => __('flipbook::pages.leads.fields.email'), 'required' => true, 'autocomplete' => 'email']];
        foreach (['name' => ['text', 'name'], 'company' => ['text', 'organization'], 'phone' => ['tel', 'tel']] as $name => [$type, $complete]) {
            if (($form->ask[$name] ?? 'off') !== 'off') {
                $fields[] = ['name' => $name, 'type' => $type, 'label' => __("flipbook::pages.leads.fields.$name"), 'required' => $form->ask[$name] === 'required', 'autocomplete' => $complete];
            }
        }
        if ($form->question !== null) {
            $fields[] = ['name' => 'answer', 'type' => 'text', 'label' => $form->question];
        }
        if ($form->consent !== null) {
            $fields[] = ['name' => 'consent', 'type' => 'checkbox', 'label' => $form->consent, 'required' => $form->consent_required];
        }
        if ($form->tracking) {
            $fields[] = ['name' => 'tracking', 'type' => 'checkbox', 'label' => __('flipbook::pages.leads.tracking_text')];
        }

        return [
            'when' => $form->place, 'page' => $form->place === 'page' ? $form->free_pages : null, 'required' => $form->required,
            'title' => $form->title ?? __('flipbook::pages.leads.title.'.($form->place === 'download' ? 'download' : 'read')),
            'text' => $form->text ?? ($form->place === 'download' ? null : __('flipbook::pages.leads.text', ['count' => $pages])),
            'button' => $form->button ?? __('flipbook::pages.leads.button.'.($form->place === 'download' ? 'download' : 'read')), 'fields' => $fields,
        ] + ($form->privacy_url === null ? [] : ['privacy' => ['label' => __('flipbook::pages.leads.privacy'), 'href' => $form->privacy_url]]);
    }

    private function asked(LeadForm $form, string $field): string
    {
        return $form->ask[$field] ?? 'off';
    }

    /** @return \Illuminate\Database\Eloquent\Builder<Delivery> */
    private function undelivered(Publication $publication): \Illuminate\Database\Eloquent\Builder
    {
        return Delivery::query()->whereIn('lead_id', $publication->leads()->select('id'))->whereNull('done_at');
    }

    private function back(Publication $publication, bool $saved = false): RedirectResponse
    {
        return new RedirectResponse(route('flipbook.publications.leads', ['publication' => $publication->id] + ($saved ? ['saved' => 1] : [])), 303);
    }
}
