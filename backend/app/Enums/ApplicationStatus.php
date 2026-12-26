<?php

namespace App\Enums;

enum ApplicationStatus: string
{
    case Published = 'published';
    case Closed = 'closed';
}
