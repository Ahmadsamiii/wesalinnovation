<?php

namespace App\Support\Contracts;

use Illuminate\Validation\ValidationException;

/** ما ترسله صفحة التوقيع: رسمه أو صورته، مع الموافقة. لعقد المشروع وعقد الخدمات معًا. */
class SignatureInk
{
    /**
     * @return array<string, list<string>>
     */
    public static function rules(): array
    {
        return ['consent' => ['accepted'], 'strokes' => ['required_without:image', 'nullable', 'string'], 'image' => ['nullable', 'string']];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return ['consent.*' => __('contracts.server.invalid.consent'), 'strokes.*' => __('contracts.server.invalid.strokes')];
    }

    /**
     * التوقيع من صورته إن أُرسلت، وإلا فمن رسمه.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function read(array $data): array
    {
        $field = filled($data['image'] ?? null) ? 'image' : 'strokes';
        $ink = $field === 'image' ? SignatureImage::read($data['image']) : Strokes::read($data['strokes'] ?? null);

        return $ink ?? throw ValidationException::withMessages([$field => __('contracts.server.invalid.'.($field === 'image' ? 'signature' : 'strokes'))]);
    }
}
