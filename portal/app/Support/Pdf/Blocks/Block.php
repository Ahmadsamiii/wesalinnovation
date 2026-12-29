<?php

namespace App\Support\Pdf\Blocks;

use App\Support\Pdf\Canvas;
use App\Support\Pdf\Column;

/** جزء من الوثيقة يعرف ارتفاعه وكيف يُرسم، وكيف يُقسَّم حين لا تكفيه الصفحة. القياس بالمليمتر. */
abstract class Block
{
    abstract public function height(): float;

    abstract public function draw(Canvas $canvas, Column $column, float $top): void;

    public function marginTop(): float
    {
        return 0;
    }

    public function marginBottom(): float
    {
        return 0;
    }

    /** عنوان لا يُترك آخر الصفحة دون ما بعده. */
    public function leadsNext(): bool
    {
        return false;
    }

    /** أقل ارتفاع يصح أن يبدأ به آخر الصفحة. */
    public function leadingHeight(): float
    {
        return $this->height();
    }

    /**
     * جزء يسعه الارتفاع المتاح، وما بقي بعده. null حين لا يصح تقسيمها.
     *
     * @return ?array{self, self}
     */
    public function split(float $room): ?array
    {
        return null;
    }
}
