<?php

namespace Bale\Samvada\Enums;

enum MessageVisibility: string
{
    case Reply = 'reply';

    case Internal = 'internal';
}
