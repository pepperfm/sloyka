<?php

declare(strict_types=1);

namespace Framework\Routing;

use RuntimeException;

/** Входной параметр совпавшего маршрута не соответствует объявленному типу. */
final class InputError extends RuntimeException
{
}
