<?php

declare(strict_types=1);

namespace Capell\LoginAudit\Policies;

use Capell\Admin\Policies\Concerns\ResolvesShieldPermission;
use Capell\Admin\Support\SiteScope;
use Capell\Core\Contracts\Permissions\UserAccess;
use Capell\LoginAudit\Models\LoginAudit;
use Illuminate\Foundation\Auth\User;
use Throwable;

final class LoginAuditPolicy
{
    use ResolvesShieldPermission;

    private const string SUBJECT = 'LoginAudit';

    public function viewAny(User $user): bool
    {
        return SiteScope::isGlobalActor($user)
            && $this->hasAnyPermission($user, ['view_any', 'view']);
    }

    public function view(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, LoginAudit $audit): bool
    {
        return false;
    }

    public function delete(User $user, LoginAudit $audit): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    private function hasAnyPermission(User $user, array $abilities): bool
    {
        foreach ($abilities as $ability) {
            try {
                if (resolve(UserAccess::class)->hasPermission($user, self::permission($ability, self::SUBJECT))) {
                    return true;
                }
            } catch (Throwable) {
                continue;
            }
        }

        return false;
    }
}
