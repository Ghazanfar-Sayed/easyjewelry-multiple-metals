<?php

namespace App\Services\IpBlocking;

use RuntimeException;

/** A rule change IpBlocker refused (invalid value, duplicate, or it would lock the admin out); the message is for the admin. */
class IpRuleRejected extends RuntimeException {}
