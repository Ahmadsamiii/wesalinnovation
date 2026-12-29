<?php

namespace App\Enums;

enum LinkPurpose: string
{
    case Invite = 'invite';
    case Reset = 'reset';
}
