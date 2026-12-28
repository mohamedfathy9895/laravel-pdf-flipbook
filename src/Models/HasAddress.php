<?php

declare(strict_types=1);

namespace FlipbookKit\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * An address with a readable name in it. When the name changes, the old one goes
 * on leading here. Old names belong to the thing itself, not to its next name,
 * so there are never chains or loops.
 *
 * @property int $id
 * @property string $slug
 */
trait HasAddress
{
    /** Names must differ within a scope: 0 for publications, or the publication of an article. */
    abstract protected function addressScope(): int;

    /** The column of flipbook_redirects that holds our id. */
    abstract protected static function redirectColumn(): string;

    protected static function bootHasAddress(): void
    {
        self::creating(static function (self $model): void {
            $wanted = self::cleanSlug($model->slug ?? $model->title) ?? strtolower(class_basename(self::class));
            for ($slug = $wanted, $i = 2; ! $model->mayUse($slug); $i++) {
                $slug = "$wanted-$i";
            }
            $model->slug = $slug;
        });
        self::updated(static function (self $model): void {
            if ($model->wasChanged('slug')) {
                $old = $model->getOriginal('slug');
                $model->redirects()->whereIn('slug', [$model->slug, $old])->delete();
                Redirect::query()->create([
                    'scope' => $model->addressScope(), 'slug' => $old,
                    'publication_id' => $model->publication_id ?? $model->id, self::redirectColumn() => $model->id,
                ]);
            }
        });
    }

    /** Keeps Arabic and other letters, which browsers show as they are. Null when nothing is left. */
    public static function cleanSlug(string $from): ?string
    {
        return Str::limit(Str::slug($from, language: null), 200, '') ?: null;
    }

    /** Not when something else has the name, or had it: its old links would then lead here. */
    public function mayUse(string $slug): bool
    {
        $taken = Redirect::query()->where('scope', $this->addressScope())->where('slug', $slug)->first();

        return ($taken === null || $taken->getAttribute(self::redirectColumn()) === $this->id)
            && ! self::inScope($this->addressScope())->where('slug', $slug)->when($this->exists, fn (Builder $query) => $query->whereKeyNot($this->id))->exists();
    }

    /** By the name it has now or, failing that, by one it had. */
    public static function findByAddress(string $slug, int $scope = 0): ?self
    {
        $old = static fn () => Redirect::query()->where('scope', $scope)->where('slug', $slug)->value(self::redirectColumn());

        return self::inScope($scope)->where('slug', $slug)->first() ?? self::query()->find($old());
    }

    /** @return Builder<Redirect> */
    private function redirects(): Builder
    {
        return Redirect::query()->where('scope', $this->addressScope())->where(self::redirectColumn(), $this->id);
    }

    /** @return Builder<self> */
    private static function inScope(int $scope): Builder
    {
        return self::query()->when($scope !== 0, static fn (Builder $query) => $query->where('publication_id', $scope));
    }
}
