<?php

namespace App\Support;

enum AttemptResult
{
    case Passed;
    case Wrong;
    case Locked;
}
