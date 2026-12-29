<?php

namespace App\Support\Pdf\Blocks;

enum HeadingLevel
{
    case Article;
    case Annex;
    /** أول الملاحق يبدأ في صفحة جديدة. */
    case FirstAnnex;
}
