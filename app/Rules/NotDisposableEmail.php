<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Refuses throwaway email services (security plan S4): fake accounts made to scrape free
 * previews or spam the chats. The list is in config/taalim.php (disposable_email_domains).
 */
class NotDisposableEmail implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $domain = mb_strtolower(trim((string) substr(strrchr((string) $value, '@') ?: '', 1)));
        if ($domain === '') {
            return;
        }

        foreach (config('taalim.disposable_email_domains', []) as $blocked) {
            if ($domain === $blocked || str_ends_with($domain, '.'.$blocked)) {
                $fail(__('Use your own email address: temporary email services are not accepted.'));

                return;
            }
        }
    }
}
