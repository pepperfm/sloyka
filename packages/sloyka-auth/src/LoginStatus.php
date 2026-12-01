<?php

declare(strict_types=1);

namespace Sloyka\Auth;

enum LoginStatus
{
    case Authenticated;
    case InvalidCredentials;
    case Forbidden;
    case Throttled;
}
