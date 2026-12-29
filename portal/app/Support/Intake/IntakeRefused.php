<?php

namespace App\Support\Intake;

use RuntimeException;

/** طلب صحيح التوقيع لا يمكن تنفيذه. رسالته تُعاد للمرسل، فلا تحمل بيانات شخص. */
class IntakeRefused extends RuntimeException {}
