<?php

namespace App\Services\Material;

use RuntimeException;

/** A type, unit or material cannot be deleted because other rows (materials, bill lines) refer to it (decision M2). */
final class InUseException extends RuntimeException
{
}
