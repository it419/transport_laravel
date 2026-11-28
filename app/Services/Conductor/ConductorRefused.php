<?php

namespace App\Services\Conductor;

use RuntimeException;

/** A conductor change refused by a rule (Aadhaar twice, approved cannot be deleted, vehicle not free…); the message is shown to the user. */
final class ConductorRefused extends RuntimeException {}
