<?php

use IslamDev\Core\Security\Models\User;

/**
 * Keep historical PHP class strings resolvable to the shared Core model.
 */
class_alias(User::class, 'App\Models\User');
