<?php

declare(strict_types=1);

namespace IslamDev\Core\Tests\Helpers;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use IslamDev\Core\Security\Models\ScopedRole;
use IslamDev\Core\Security\Models\User;
use IslamDev\Core\Security\Permissions\ScopedPermissionRegistrar;
use RuntimeException;

final class PermissionStateProbeJob implements ShouldQueue
{
    use Queueable;

    private static ?User $previousUser = null;

    private static ?string $previousPermission = null;

    public function __construct(
        public string $run,
        public int $sequence,
        public int $userId,
        public string $roleName,
        public string $permission,
        public bool $revoke = false,
    ) {}

    public function handle(ScopedPermissionRegistrar $registrar): void
    {
        require base_path('tests/bootstrap.php');

        if (preg_match('/\Apermission56_[a-f0-9]{12}\z/', $this->run) !== 1) {
            throw new RuntimeException('Invalid permission worker fixture.');
        }

        $tenantKey = tenancy()->initialized ? (string) tenant()->getTenantKey() : null;
        $priorGrant = self::$previousUser?->can(self::$previousPermission);
        $user = User::query()->findOrFail($this->userId);
        $allowedBefore = $user->can($this->permission);
        $permissionsBefore = $user->getAllPermissions()->pluck('name')->all();
        $cacheStore = $registrar->getCacheRepository();
        $warmBefore = $cacheStore->has($registrar->cacheKey);

        if ($this->revoke) {
            ScopedRole::findByName($this->roleName, $user->guardName())
                ->revokePermissionTo($this->permission);
        }

        $keyPresentAfterAction = $cacheStore->has($registrar->cacheKey);
        $allowedAfter = $user->can($this->permission);
        $permissionsAfter = $user->getAllPermissions()->pluck('name')->all();

        self::$previousUser = $user;
        self::$previousPermission = $this->permission;

        $written = file_put_contents('/work/'.$this->run.'.jsonl', json_encode([
            'type' => 'job',
            'pid' => getmypid(),
            'sequence' => $this->sequence,
            'tenant' => $tenantKey,
            'database' => DB::selectOne('SELECT current_database() AS name')->name,
            'key' => $registrar->cacheKey,
            'prior_grant' => $priorGrant,
            'allowed_before' => $allowedBefore,
            'allowed_after' => $allowedAfter,
            'permissions_before' => $permissionsBefore,
            'permissions_after' => $permissionsAfter,
            'key_warm_before' => $warmBefore,
            'key_present_after_action' => $keyPresentAfterAction,
        ], JSON_THROW_ON_ERROR)."\n", FILE_APPEND | LOCK_EX);

        if ($written === false) {
            throw new RuntimeException('Could not record the permission worker observation.');
        }
    }
}
