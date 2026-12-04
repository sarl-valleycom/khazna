<?php

namespace App\Support\Monitors;

use RuntimeException;

/** A monitor target that is, or resolves to, an address inside a private or local network. */
class BlockedHost extends RuntimeException {}
