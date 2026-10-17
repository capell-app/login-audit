<?php

declare(strict_types=1);

namespace Capell\LoginAudit\Filament\Extenders;

use Capell\Admin\Contracts\Extenders\AdminPanelExtender;
use Capell\LoginAudit\Http\Middleware\AdminActivityMiddleware;
use Filament\Panel;

final class LoginAuditAdminPanelExtender implements AdminPanelExtender
{
    public function extend(Panel $panel): void
    {
        // LoginAuditResource is contributed through the admin surface registry. The
        // vendor plugin would add a resource to an already-built panel on a late
        // install, which withholds the panel until the next process.
        $panel->middleware([AdminActivityMiddleware::class], isPersistent: true);
    }
}
