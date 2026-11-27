<?php

namespace App\Services\Vendor;

use DomainException;

/** A vendor action the rules refuse (PAN taken, vehicle not free…); the message is shown to the user. */
final class VendorRefused extends DomainException {}
