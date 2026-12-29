<?php

declare(strict_types=1);

namespace App\Models;

use IslamDev\Core\Security\Models\User as CoreUser;

// Existing imports and serialized records must resolve to the same Core class.
class_alias(CoreUser::class, User::class);
