<?php

namespace App\Enums;

/** نسخ كل قالب: لغتان وصيغتان، وما لا يختلف بينها كعناوين النسخة. */
enum MessageVariant: string
{
    case ArabicMale = 'ar-m';
    case ArabicFemale = 'ar-f';
    case EnglishMale = 'en-m';
    case EnglishFemale = 'en-f';
    case All = 'all';

    /** من لم يُعرف جنسه يُكتب له بصيغة المذكر إن عُدّلت، وإلا بالأصل المحايد. */
    public static function of(string $locale, string $look): self
    {
        return self::from(($locale === 'en' ? 'en' : 'ar').($look === 'f' ? '-f' : '-m'));
    }

    /**
     * @return list<self>
     */
    public static function texts(): array
    {
        return [self::ArabicMale, self::ArabicFemale, self::EnglishMale, self::EnglishFemale];
    }

    /** اللغة نفسها بالصيغة الأخرى. */
    public function other(): self
    {
        return match ($this) {
            self::ArabicMale => self::ArabicFemale,
            self::ArabicFemale => self::ArabicMale,
            self::EnglishMale => self::EnglishFemale,
            self::EnglishFemale => self::EnglishMale,
            self::All => self::All,
        };
    }

    /** لغة النص. وما لا لغة له يُقرأ بلغة الصفحة. */
    public function locale(): string
    {
        return $this === self::All ? app()->getLocale() : substr($this->value, 0, 2);
    }

    public function look(): string
    {
        return $this === self::All ? 'm' : substr($this->value, -1);
    }
}
