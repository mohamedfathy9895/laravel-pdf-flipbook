<?php

declare(strict_types=1);

namespace FlipbookKit\Http;

use Closure;
use FlipbookKit\Models\Article;
use FlipbookKit\Models\Publication;
use Illuminate\Contracts\Validation\ValidationRule;

/** The name in the address of a publication or an article: something must be left of it, and nobody else may have it. */
final class AddressRule implements ValidationRule
{
    public function __construct(private readonly Publication|Article $model) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $slug = is_string($value) ? $this->model::cleanSlug($value) : null;
        if ($slug === null) {
            $fail('validation.required')->translate();
        } elseif (! $this->model->mayUse($slug)) {
            $fail('validation.unique')->translate();
        }
    }
}
