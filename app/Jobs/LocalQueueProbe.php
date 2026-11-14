<?php

namespace App\Jobs;

use IslamDev\Core\Tenancy\Jobs\LocalQueueProbe as CoreLocalQueueProbe;

/**
 * Preserve the serialized class name for pending, delayed, reserved, and retryable legacy jobs.
 */
class LocalQueueProbe extends CoreLocalQueueProbe {}
