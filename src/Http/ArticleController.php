<?php

declare(strict_types=1);

namespace FlipbookKit\Http;

use FlipbookKit\Articles\Relocator;
use FlipbookKit\Models\Article;
use FlipbookKit\Models\Publication;
use FlipbookKit\Storage\Delivery;
use FlipbookKit\Storage\Pictures;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Factory as Validator;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response;

/** The articles of a publication: for the publisher, and their pictures for readers. */
final class ArticleController
{
    public function __construct(
        private readonly Access $access,
        private readonly Validator $validator,
        private readonly Pictures $pictures,
        private readonly Delivery $delivery,
    ) {}

    public function index(Request $request, int $publication): JsonResponse
    {
        return new JsonResponse(['articles' => self::list($this->access->published($request, $publication))]);
    }

    public function store(Request $request, int $publication): JsonResponse
    {
        $publication = $this->access->published($request, $publication);
        $article = $publication->articles()->make($this->input($request, $publication, null));
        $article->setRelation('publication', $publication)->save();

        return new JsonResponse(self::describe($article), 201);
    }

    /** Changes only what is given. */
    public function update(Request $request, int $article): JsonResponse
    {
        $article = $this->article($request, $article);
        $input = $this->input($request, $article->publication, $article);
        if (isset($input['slug'])) {
            $input['slug'] = Article::cleanSlug($input['slug']);
        }
        // Whoever looks at the pages of an article settles where it is.
        $settled = $request->boolean('confirmed') || isset($input['first_page']) || isset($input['last_page']);
        $article->fill($input)->forceFill($settled ? ['version_id' => $article->publication->current_version_id ?? $article->version_id] : [])->save();

        return new JsonResponse(self::describe($article));
    }

    public function destroy(Request $request, int $article): JsonResponse
    {
        $this->article($request, $article)->delete();

        return new JsonResponse(['deleted' => $article]);
    }

    /** A JPEG in "image"; without it the article has no picture any more. */
    public function picture(Request $request, int $article): JsonResponse
    {
        $article = $this->article($request, $article);
        $file = $request->file('image');
        if ($file === null) {
            $this->pictures->remove($article);
            $article->forceFill(['image_disk' => null, 'image_path' => null, 'share_path' => null, 'image_page' => null])->save();

            return new JsonResponse(self::describe($article));
        }
        abort_unless($file instanceof UploadedFile && $file->isValid(), 422);
        try {
            $this->pictures->forArticle($article, (string) $file->get());
            $article->forceFill(['image_page' => $request->integer('page') ?: null])->save();
        } catch (InvalidArgumentException $e) {
            return new JsonResponse(['error' => 'invalid', 'message' => $e->getMessage()], 422);
        }

        return new JsonResponse(self::describe($article));
    }

    /** For readers. */
    public function file(Request $request, int $article, string $file): Response
    {
        $article = Article::query()->find($article);
        abort_unless($article !== null && ($this->access->mayReadNow($request, $article->publication) || $this->access->mayPublish($request, $article->publication)), 404);
        abort_if($article->pictureIsClosed() && ! $this->access->mayPublish($request, $article->publication), 404);
        $path = $file === 'share.jpg' ? $article->share_path : ($file === 'image.jpg' ? $article->image_path : null);
        abort_if($path === null, 404);

        return $this->delivery->respond($request, (string) $article->image_disk, $path, 'image/jpeg');
    }

    /** @return list<array<string, mixed>> */
    public static function list(Publication $publication): array
    {
        // First, because it settles those whose pages are where they were.
        $open = app(Relocator::class)->suggest($publication);

        return $publication->articles()->get()->map(static fn (Article $article): array => self::describe($article->setRelation('publication', $publication))
            + (array_key_exists($article->id, $open) ? ['moved' => true, 'suggested_page' => $open[$article->id]] : []))->all();
    }

    /** @return array<string, mixed> */
    public static function describe(Article $article): array
    {
        return $article->only(['id', 'slug', 'title', 'section', 'author', 'excerpt', 'first_page', 'last_page'])
            + ['url' => $article->url(), 'image' => $article->pictureUrl(closed: true)];
    }

    /** @return array<string, mixed> */
    private function input(Request $request, Publication $publication, ?Article $article): array
    {
        $rule = $article === null ? 'required' : 'sometimes|required';
        $last = ($publication->currentVersion ?? $publication->latestVersion)?->page_count ?? 1_000_000;
        $input = $this->validator->make($request->all(), [
            'title' => "$rule|string|max:255",
            // A new article gets its address from its title. Later, old links go on leading here.
            'slug' => $article === null ? 'prohibited' : ['bail', 'sometimes', 'required', 'string', 'max:255', new AddressRule($article)],
            'section' => 'nullable|string|max:255',
            'author' => 'nullable|string|max:255',
            'excerpt' => 'nullable|string|max:1000',
            'first_page' => "$rule|integer|min:1|max:$last",
            'last_page' => ['nullable', 'integer', 'min:'.max(1, $request->integer('first_page', $article?->first_page ?? 1)), "max:$last"],
        ])->validate();
        // A first page behind the last one takes it along.
        if (isset($input['first_page'])) {
            $input['last_page'] ??= max((int) $input['first_page'], $article?->last_page ?? 0);
        } elseif (array_key_exists('last_page', $input)) {
            $input['last_page'] ??= $article->first_page;
        }

        return $input;
    }

    private function article(Request $request, int $id): Article
    {
        $article = Article::query()->find($id);
        $article?->setRelation('publication', $this->access->published($request, $article->publication_id));
        // Also asks people who are not signed in to do so first.
        $article ?? $this->access->published($request, 0);

        return $article;
    }
}
