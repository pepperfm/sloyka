<?php

declare(strict_types=1);

namespace Sloyka\Auth\Login;

enum LoginStatus
{
    case Authenticated;
    case InvalidCredentials;
    case Forbidden;
    case Throttled;
}
