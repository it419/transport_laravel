<?php

namespace App\Services\Installments;

use DomainException;

/** An advance action the rules refuse (already active, above the bill, approved…); the message is shown to the user. */
final class AdvanceRefused extends DomainException {}
