<?php

namespace App\Services\Task;

use DomainException;

/** A task action the rules refuse (already decided, nothing to reassign…); the message is shown to the user. */
final class TaskRefused extends DomainException {}
