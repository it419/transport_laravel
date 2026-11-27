<?php

namespace App\Services\Battery;

use RuntimeException;

/** A battery change refused by a rule (one active battery per vehicle, a serial twice, approved is final…); the message is shown to the user. */
final class BatteryRefused extends RuntimeException {}
