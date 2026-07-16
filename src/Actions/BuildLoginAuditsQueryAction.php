<?php

declare(strict_types=1);

namespace Capell\LoginAudit\Actions;

use Capell\Core\Models\Site;
use Capell\LoginAudit\Models\LoginAudit;
use Illuminate\Database\Eloquent\Builder;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

final class BuildLoginAuditsQueryAction
{
    use AsFake;
    use AsObject;

    /**
     * @return Builder<LoginAudit>
     */
    public function handle(
        ?Site $site = null,
        ?int $hours = null,
        int $limit = 20,
    ): Builder {
        // Site filter is a no-op: LoginAudit has no site_id column and there
        // is no user-site pivot table in core. The $site parameter is accepted for
        // future use when such a linkage is introduced.
        return LoginAudit::query()
            ->with('authenticatable')
            ->when(
                $hours !== null,
                fn (Builder $query): Builder => $query->where('login_at', '>=', now()->subHours(max(1, $hours))),
            )
            ->latest('login_at')
            ->limit(max(1, $limit));
    }
}
