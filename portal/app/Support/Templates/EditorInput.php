<?php

namespace App\Support\Templates;

use App\Enums\MessageVariant;
use App\Models\User;

/** ما يصل من صفحة الرسالة إلى مسودتها: حقول النسخة، ومعها ما لا يختلف بين النسخ. */
final class EditorInput
{
    /**
     * @param  array<string, mixed>  $input  fields وoptions كما كُتبا، وseen رقم المنشور حين فُتحت الصفحة، وreset حقل يعود إلى أصله
     */
    public static function save(User $user, MessageRef $ref, array $input): void
    {
        foreach (['fields' => $ref, 'options' => $ref->with(MessageVariant::All)] as $scope => $at) {
            // الحقل الذي أُخلي يصل null بعد تنظيف الطلب، ومعناه هنا نص فارغ لا عودة إلى الأصل.
            $values = array_map(fn (mixed $value): mixed => $value ?? '', self::map($input[$scope] ?? null));
            $reset = $input['reset'] ?? null;

            if (is_string($reset) && isset(Catalog::fields($at)[$reset])) {
                $values[$reset] = null;
            }

            if ($values !== [] && Catalog::knows($at)) {
                Drafts::save($user, $at, $values, (int) (self::map($input['seen'] ?? null)[$scope] ?? 0));
            }
        }
    }

    /**
     * @return array<array-key, mixed>
     */
    private static function map(mixed $value): array
    {
        return is_array($value) ? $value : [];
    }
}
