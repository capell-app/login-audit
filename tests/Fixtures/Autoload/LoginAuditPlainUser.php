<?php

declare(strict_types=1);

namespace Capell\LoginAudit\Tests\Fixtures\Autoload;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * A host application's user model that knows nothing about Login Audit: no
 * upstream trait, no authentications() relation.
 */
final class LoginAuditPlainUser extends Authenticatable
{
    use Notifiable;

    protected $table = 'users';

    protected $guarded = [];
}
