<?php

namespace App\Services\Driver;

use RuntimeException;

/** A driver change refused by a rule (licence twice, approved cannot be deleted, vehicle not free…); the message is shown to the user. */
final class DriverRefused extends RuntimeException {}
