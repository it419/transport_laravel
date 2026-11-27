<?php

namespace App\Services\Assets;

use RuntimeException;

/** A stock change refused by a rule (duplicate row, not enough stock, moved rows, …); the message is shown to the user. */
final class StockRefused extends RuntimeException {}
