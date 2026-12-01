<?php

declare(strict_types=1);

namespace Sloyka\Routing\Url;

enum UrlReference
{
    case Path;
    case AbsoluteUrl;
}
