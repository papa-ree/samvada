<?php

namespace Bale\Samvada\Enums;

enum MessageDirection: string
{
    case In = 'in';

    case Out = 'out';

    case System = 'system';
}
