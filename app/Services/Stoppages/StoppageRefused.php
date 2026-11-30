<?php

namespace App\Services\Stoppages;

use RuntimeException;

/** A Route Management change refused for a reason the user can act on (the message is shown as it is). */
final class StoppageRefused extends RuntimeException {}
