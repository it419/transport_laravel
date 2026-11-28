<?php

namespace App\Services\Continue;

use RuntimeException;

/** A continue request refused by a rule (not discontinued, vehicle no longer offered, no remarks…); the message is shown to the user. */
final class ContinueRefused extends RuntimeException {}
