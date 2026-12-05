<?php

namespace App\Rules;

use App\Models\User;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Str;

/** E-mail addresses are unique regardless of letter case, like the `lower(email)` index (T-AUTH-03). */
class UniqueEmail implements ValidationRule
{
    public function __construct(private readonly ?int $ignoreUserId = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $taken = User::query()
            ->whereRaw('lower(email) = ?', [Str::lower((string) $value)])
            ->when($this->ignoreUserId !== null, fn ($q) => $q->whereKeyNot($this->ignoreUserId))
            ->exists();

        if ($taken) {
            $fail(__('validation.custom.email.taken'));
        }
    }
}
