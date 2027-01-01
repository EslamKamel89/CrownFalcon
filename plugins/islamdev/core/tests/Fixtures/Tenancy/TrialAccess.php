<?php

declare(strict_types=1);

namespace Tests\Trial;

use Illuminate\Auth\GenericUser;
use Illuminate\Auth\RequestGuard;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/** Test-only host and session boundary. A local actor still needs a live database grant. */
final readonly class TrialAccess
{
    public const A = '00000000-0000-4000-8000-00000000000a';

    public const B = '00000000-0000-4000-8000-00000000000b';

    /**
     * @param  string  $tenantId  Verified host assignment.
     * @param  int  $actorId  Guard's local ID.
     * @param  string  $binding  Non-secret scope, actor and session fingerprint.
     */
    public function __construct(public string $tenantId, public int $actorId, public string $binding) {}

    /**
     * @param  string  $tenantId  Verified storage owner.
     * @return void Rejects the wrong tenant before even looking up the local actor.
     *
     * @throws AccessDeniedHttpException When the identities disagree.
     */
    public function requireTenant(string $tenantId): void
    {
        if ($this->tenantId !== $tenantId) {
            throw new AccessDeniedHttpException;
        }
    }

    /**
     * @param  bool  $member  Actor still belongs to this tenant.
     * @param  bool  $edit  Operation changes data.
     * @param  bool  $editor  Actor has a current local write grant.
     * @return void Permit members to read and only editors to change records.
     *
     * @throws AccessDeniedHttpException For absent membership or insufficient permission.
     */
    public static function requireAccess(bool $member, bool $edit, bool $editor): void
    {
        if (! $member || ($edit && ! $editor)) {
            throw new AccessDeniedHttpException;
        }
    }

    /**
     * Resolve the fixture guard anew, never reusing a previously authenticated request.
     *
     * @param  Request  $request  Current web request with a server-owned session.
     * @return self Identity scoped to this request.
     *
     * @throws AccessDeniedHttpException For a foreign host or absent or mismatched session.
     */
    public static function resolve(Request $request): self
    {
        $id = match ($request->getHost()) {
            'a.localhost' => self::A,
            'b.localhost' => self::B,
            default => throw new AccessDeniedHttpException,
        };
        $guard = new RequestGuard(static function (Request $request) use ($id): ?GenericUser {
            $login = $request->session()->get('trial');
            if (($login['tenant'] ?? null) !== $id || ! is_int($login['actor'] ?? null)) {
                return null;
            }

            return new GenericUser(['id' => $login['actor']]);
        }, $request);
        $actor = $guard->id();
        if ($actor === null) {
            throw new AccessDeniedHttpException;
        }

        return new self($id, $actor, hash('sha256', $id.':'.$actor.':'.$request->session()->getId()));
    }
}
