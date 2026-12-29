<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * بريد الشركة بأحرف لاتينية وحدها. قاعدة البيانات تساوي «víctim» بـ «victim»، فلو
 * قُبلت الحروف المشكولة لصار لكل صيغة منها عدّاد محاولات مستقل على الحساب نفسه.
 */
class CompanyEmail
{
    /**
     * @return list<string>
     */
    public static function rules(): array
    {
        $domain = preg_quote(config('portal.company_domain'), '/');

        return ['required', 'string', 'max:255', 'regex:/\\A[A-Za-z0-9._%+\\-]+@'.$domain.'\\z/i'];
    }

    public static function isCompany(string $email): bool
    {
        return str_ends_with(mb_strtolower($email), '@'.config('portal.company_domain'));
    }

    /**
     * الدخول والاستعادة: أي بريد بأحرف لاتينية وحدها، فالعملاء بريدهم خارج الشركة.
     *
     * @return list<string>
     */
    public static function signInRules(): array
    {
        return ['required', 'string', 'max:255', 'regex:/\\A[A-Za-z0-9._%+\\-]+@[A-Za-z0-9\\-]+(\\.[A-Za-z0-9\\-]+)+\\z/'];
    }

    /**
     * @return array<string, string>
     */
    public static function signInMessages(): array
    {
        return ['email.required' => __('portal.login.email_required'), 'email.*' => __('portal.login.email_invalid')];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'email.required' => __('portal.login.email_required'),
            'email.*' => __('portal.login.email_company', ['domain' => config('portal.company_domain')]),
        ];
    }

    public static function normalize(string $email): string
    {
        return Str::lower($email);
    }
}
