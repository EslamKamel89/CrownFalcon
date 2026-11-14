<?php

namespace Tests\Support;

use IslamDev\Core\Tests\Helpers\QueueProbeJob as CoreQueueProbeJob;

/**
 * Retain the serialized name used by existing test jobs and infrastructure restart checks.
 */
final class QueueProbeJob extends CoreQueueProbeJob {}
