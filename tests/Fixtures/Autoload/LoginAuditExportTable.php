<?php

declare(strict_types=1);

namespace Capell\LoginAudit\Tests\Fixtures\Autoload;

use Capell\LoginAudit\Filament\Resources\LoginAudits\LoginAuditResource;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Override;

final class LoginAuditExportTable extends TableWidget
{
    #[Override]
    public function table(Table $table): Table
    {
        return LoginAuditResource::table($table->query(LoginAuditResource::getEloquentQuery()));
    }
}
