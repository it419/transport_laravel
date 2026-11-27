<?php

namespace App\Services\Seats;

use RuntimeException;

/** A seat limit change refused by a rule (one limit per academy); the message is shown to the user. */
final class SeatRefused extends RuntimeException {}
