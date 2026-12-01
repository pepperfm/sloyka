<?php

declare(strict_types=1);

namespace Sloyka\Routing;

enum UrlReference
{
    case Path;
    case AbsoluteUrl;
}
