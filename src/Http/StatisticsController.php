<?php

declare(strict_types=1);

namespace FlipbookKit\Http;

use FlipbookKit\Models\Publication;
use FlipbookKit\Models\Visit;
use FlipbookKit\Statistics\Counter;
use FlipbookKit\Statistics\Day;
use FlipbookKit\Statistics\Person;
use FlipbookKit\Statistics\Recorder;
use FlipbookKit\Statistics\Robots;
use FlipbookKit\Statistics\Totals;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Factory as Validator;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Takes the reports of readers, and shows publishers what they add up to. */
final class StatisticsController
{
    /** Days that can be looked at together. */
    public const PERIODS = [7, 30, 90, 365];

    public function __construct(private readonly Access $access, private readonly Totals $totals, private readonly Passes $passes) {}

    /** What a reader did so far: see resources/js/visit.js. */
    public function report(Request $request, Recorder $recorder, Counter $counter, Validator $validator, int $version): JsonResponse
    {
        $version = $this->access->version($request, $version);
        // Publishers look at their own pages all the time.
        if (! config('flipbook.statistics.enabled') || $this->access->mayPublish($request, $version->publication)) {
            return new JsonResponse(['stop' => true]);
        }
        if ($request->boolean('automated') || Robots::is($request->userAgent())) {
            // Those that say what they are were counted when they opened the page.
            if (! Robots::is($request->userAgent())) {
                $counter->add($version->publication_id, 'filtered');
            }

            return new JsonResponse(['stop' => true]);
        }
        $input = $validator->make($request->all(), [
            'visit' => ['required', 'string', 'regex:~^[0-9a-f]{32}$~D'], 'article' => 'nullable|integer', 'referrer' => 'nullable|string|max:2000',
            'pages' => 'present|array|max:'.max(1, (int) $version->page_count), 'pages.*' => 'integer|min:0|max:100000',
            'last' => 'required|integer|min:1|max:'.max(1, (int) $version->page_count), 'seconds' => 'required|integer|min:0|max:100000',
            'actions' => 'present|array|max:200', 'actions.*' => 'array|size:2', 'actions.*.0' => 'required|string|max:20', 'actions.*.1' => 'present|nullable|string|max:200',
        ])->validate();
        $going = $recorder->record($request, $version, [
            'visit' => $input['visit'], 'article' => isset($input['article']) ? (int) $input['article'] : null, 'referrer' => $input['referrer'] ?? null,
            'pages' => array_map(intval(...), array_filter($input['pages'], is_int(...), ARRAY_FILTER_USE_KEY)),
            'last' => (int) $input['last'], 'seconds' => (int) $input['seconds'],
            'actions' => array_values(array_map(static fn (array $action): array => [(string) $action[0], (string) $action[1]], $input['actions'])),
        ], $this->person($request, $version->publication));

        return new JsonResponse(['stop' => false, 'over' => ! $going]);
    }

    public function show(Request $request, Assets $assets, Factory $views, int $publication): View
    {
        $publication = $this->access->published($request, $publication);
        $days = $this->period($request);
        [$from, $to] = [Day::ago($days - 1), Day::today()];
        $kinds = $this->totals->between($publication, $from, $to);
        $version = $publication->currentVersion;
        $sum = static fn (string $kind, string $what = 'count'): int => array_sum(array_column($kinds[$kind] ?? [], $what));
        $visits = $sum('visits');

        $daily = $this->totals->days($publication, $from, $to);
        $pages = $version === null ? [] : $this->pages($kinds, $version->id, (int) $version->page_count);

        return $views->make('flipbook::statistics', [
            'assets' => $assets, 'publication' => $publication, 'enabled' => (bool) config('flipbook.statistics.enabled'),
            'period' => $days, 'periods' => self::PERIODS, 'keep' => (int) config('flipbook.statistics.keep_days'),
            'visits' => $visits, 'filtered' => $sum('filtered'),
            'tiles' => [
                'visits' => number_format($visits), 'readers' => number_format($sum('readers')),
                'average' => self::time($visits === 0 ? 0 : intdiv($sum('visits', 'seconds'), $visits)),
                'downloads' => number_format($sum('download')), 'prints' => number_format($sum('print')), 'shares' => number_format($sum('share')), 'quotes' => number_format($sum('quote')),
            ],
            'days' => $daily, 'pages' => $pages,
            'daily' => $this->bars(array_map(static fn (string $day, array $row): array => [$day, $row['visits']], array_keys($daily), $daily), true),
            'paged' => $this->bars(array_map(static fn (array $page): array => [(string) $page['page'], $page['views']], $pages), false),
            'tables' => $this->tables($publication, $kinds),
            'people' => $this->people($publication, $from, $to),
        ]);
    }

    /** Everything on the page, for a spreadsheet. */
    public function export(Request $request, int $publication): StreamedResponse
    {
        $publication = $this->access->published($request, $publication);
        $days = $this->period($request);
        [$from, $to] = [Day::ago($days - 1), Day::today()];
        $kinds = $this->totals->between($publication, $from, $to);
        $numbers = $publication->versions()->pluck('number', 'id')->all();
        $rows = [['kind', 'name', 'pdf', 'count', 'seconds']];
        foreach ($this->totals->days($publication, $from, $to) as $day => $row) {
            $rows[] = ['visits per day', $day, '', $row['visits'], $row['seconds']];
            $rows[] = ['readers per day', $day, '', $row['readers'], ''];
        }
        $titles = $publication->articles()->pluck('title', 'id')->all();
        foreach (array_diff_key($kinds, ['visits' => 1, 'readers' => 1]) as $kind => $list) {
            foreach ($list as $row) {
                $rows[] = [$kind, $kind === 'article' ? $titles[$row['name']] ?? $row['name'] : $row['name'], $numbers[$row['version_id']] ?? '', $row['count'], $row['seconds']];
            }
        }

        return Csv::response("$publication->slug-statistics.csv", $rows);
    }

    /** Takes the name of a person, or everything about them, out of the statistics of a publication. */
    public function forget(Request $request, int $publication): RedirectResponse
    {
        $publication = $this->access->published($request, $publication);
        $person = $request->input('person');
        // The visits stay, without a name: the totals must not change.
        Visit::query()->where('publication_id', $publication->id)->where('person', is_string($person) ? $person : '')
            ->update(['person' => null, 'person_name' => null, 'lead_id' => null]);

        return new RedirectResponse(route('flipbook.publications.statistics', ['publication' => $publication->id, 'days' => $this->period($request)]), 303);
    }

    private function period(Request $request): int
    {
        return in_array($request->integer('days'), self::PERIODS, true) ? $request->integer('days') : 30;
    }

    private function person(Request $request, Publication $publication): ?Person
    {
        $lead = $this->passes->lead($request, $publication);
        $lead = $lead === null ? null : $publication->leads()->whereNotNull('tracking')->find($lead);
        if ($lead !== null) {
            return new Person('lead:'.sha1($lead->email), $lead->name === null ? $lead->email : "$lead->name ($lead->email)", $lead->id);
        }
        $user = $request->user();
        if ($user === null || ! config('flipbook.statistics.name_signed_in')) {
            return null;
        }

        return new Person($this->access->owner($request), mb_substr((string) ($user->name ?? $user->email ?? $user->getAuthIdentifier()), 0, 200));
    }

    /**
     * @param  array<string, list<array{name: string, version_id: int, count: int, seconds: int}>>  $kinds
     * @return list<array{page: int, views: int, seconds: int, left: int, average: int, heat: int}> every page of the PDF that is online
     */
    private function pages(array $kinds, int $version, int $count): array
    {
        $pages = [];
        for ($page = 1; $page <= $count; $page++) {
            $pages[$page] = ['page' => $page, 'views' => 0, 'seconds' => 0, 'left' => 0, 'average' => 0, 'heat' => 0];
        }
        foreach (['page', 'last'] as $kind) {
            foreach ($kinds[$kind] ?? [] as $row) {
                $page = (int) $row['name'];
                if ($row['version_id'] !== $version || ! isset($pages[$page])) {
                    continue;
                }
                if ($kind === 'last') {
                    $pages[$page]['left'] = $row['count'];
                } else {
                    $pages[$page] = ['views' => $row['count'], 'seconds' => $row['seconds'], 'average' => intdiv($row['seconds'], max(1, $row['count']))] + $pages[$page];
                }
            }
        }
        $most = max([1, ...array_column($pages, 'seconds')]);

        return array_values(array_map(static fn (array $page): array => ['heat' => $page['seconds'] === 0 ? 0 : max(1, (int) ceil(6 * $page['seconds'] / $most))] + $page, $pages));
    }

    /**
     * @param  array<string, list<array{name: string, version_id: int, count: int, seconds: int}>>  $kinds
     * @return array<string, list<array{string, int, int}>> name, count and seconds of the ten most frequent
     */
    private function tables(Publication $publication, array $kinds): array
    {
        $titles = $publication->articles()->pluck('title', 'id')->all();
        $name = [
            'article' => static fn (string $id): string => $titles[$id] ?? (string) __('flipbook::pages.statistics.deleted'),
            'share' => static fn (string $way): string => (string) (__('flipbook::pages.statistics.ways')[$way] ?? $way),
            'short' => static function (string $target) use ($titles): string {
                preg_match('~^(?:a(\d+)/?)?(?:p(\d+)|q(\d+))?$~', $target, $m, PREG_UNMATCHED_AS_NULL);

                return implode(', ', array_filter([
                    ($m[1] ?? null) === null ? null : ($titles[$m[1]] ?? (string) __('flipbook::pages.statistics.deleted')),
                    ($m[2] ?? null) === null ? null : (string) __('flipbook::pages.statistics.page', ['page' => $m[2]]),
                    ($m[3] ?? null) === null ? null : (string) __('flipbook::pages.statistics.quote'),
                ])) ?: (string) __('flipbook::pages.statistics.whole');
            },
        ];
        $tables = [];
        foreach (['article', 'search', 'referrer', 'share', 'short'] as $kind) {
            foreach (array_slice($kinds[$kind] ?? [], 0, 10) as $row) {
                $tables[$kind][] = [isset($name[$kind]) ? $name[$kind]($row['name']) : ($row['name'] ?: '…'), $row['count'], $row['seconds']];
            }
        }

        return $tables;
    }

    /** @return list<array{key: string, name: string, visits: int, seconds: int, pages: int, last: string}> readers who may be named */
    private function people(Publication $publication, string $from, string $to): array
    {
        return Visit::query()->where('publication_id', $publication->id)->whereBetween('day', [$from, $to])->whereNotNull('person')
            ->withCount('pages')->orderByDesc('started_at')->limit(1000)->get()->groupBy('person')
            ->map(static fn ($visits, string $key): array => [
                'key' => $key, 'name' => (string) $visits->first()->person_name, 'visits' => $visits->count(), 'seconds' => (int) $visits->sum('seconds'),
                'pages' => (int) $visits->max('pages_count'), 'last' => $visits->first()->day,
            ])->take(100)->values()->all();
    }

    /**
     * Few enough bars to tell them apart: neighbours are put together.
     *
     * @param  list<array{string, int}>  $values
     * @param  bool  $sum  whether a bar stands for all of them, or for the average
     * @return array{top: int, bars: list<array{label: string, count: int, height: int}>} heights in percent
     */
    private function bars(array $values, bool $sum): array
    {
        $size = max(1, (int) ceil(count($values) / 100));
        // Whole weeks, as days of the week differ.
        $size = $sum && $size > 1 ? 7 : $size;
        $bars = [];
        foreach (array_chunk($values, $size) as $some) {
            $count = array_sum(array_column($some, 1));
            $bars[] = [
                'label' => count($some) === 1 ? $some[0][0] : $some[0][0].' – '.$some[count($some) - 1][0],
                'count' => $sum ? $count : (int) round($count / count($some)),
            ];
        }
        $most = max([1, ...array_column($bars, 'count')]);
        $step = 10 ** (int) floor(log10($most));
        // The next round number, so that the scale can be read.
        $top = (int) (ceil($most / $step * 2) / 2 * $step) ?: 1;

        return ['top' => max($top, $most), 'bars' => array_map(static fn (array $bar): array => $bar + ['height' => (int) round(100 * $bar['count'] / max($top, $most))], $bars)];
    }

    /** Such as 4:05 or 1:02:30. */
    public static function time(int $seconds): string
    {
        return ($seconds >= 3600 ? sprintf('%d:%02d', intdiv($seconds, 3600), intdiv($seconds, 60) % 60) : (string) intdiv($seconds, 60)).sprintf(':%02d', $seconds % 60);
    }
}
