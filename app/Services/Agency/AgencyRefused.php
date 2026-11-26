<?php

namespace App\Services\Agency;

use DomainException;

/** An agency action the rules refuse (in use, already approved…); the message is shown to the user. */
final class AgencyRefused extends DomainException {}
