<?php

namespace App\Services\Generators;

use RuntimeException;

/** A generator or bill change refused by a rule (approved bill, approval out of order, …); the message is shown to the user. */
final class GeneratorRefused extends RuntimeException {}
