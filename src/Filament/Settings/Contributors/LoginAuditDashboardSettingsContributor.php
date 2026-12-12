<?php

declare(strict_types=1);

namespace Capell\LoginAudit\Filament\Settings\Contributors;

use Capell\Admin\Contracts\DashboardSettingsContributor;
use Capell\Admin\Enums\DashboardWidgetSectionEnum;

final class LoginAuditDashboardSettingsContributor implements DashboardSettingsContributor
{
    /**
     * @return list<array{key: string, label: string, group: string, section?: DashboardWidgetSectionEnum}>
     */
    public function settingsKeys(): array
    {
        return [
            [
                'key' => 'login_audits',
                'label' => __('capell-login-audit::dashboard.access_logs'),
                'group' => __('capell-login-audit::dashboard.group'),
                'section' => DashboardWidgetSectionEnum::Health,
            ],
        ];
    }
}
