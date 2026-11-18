<?php

declare(strict_types=1);

namespace Capell\LoginAudit\Support\Privacy;

use Capell\Core\Contracts\Privacy\PrivacySubjectEraser;
use Capell\Core\Contracts\Privacy\PrivacySubjectExporter;
use Capell\Core\Data\Privacy\PrivacyErasureReceiptData;
use Capell\Core\Data\Privacy\PrivacyExportSectionData;
use Capell\Core\Data\Privacy\PrivacySubject;
use Capell\Core\Enums\PrivacyErasureMode;
use Capell\LoginAudit\Actions\BuildLoginAuditPrivacyExportAction;
use Capell\LoginAudit\Actions\EraseLoginAuditPrivacyDataAction;
use Illuminate\Database\Eloquent\Model;
use Override;

/**
 * Exports and deletes a person's sign-in audit records through Core's privacy registry.
 */
final class LoginAuditPrivacyContributor implements PrivacySubjectEraser, PrivacySubjectExporter
{
    public const string KEY = 'login-audit';

    #[Override]
    public function contributor(): string
    {
        return self::KEY;
    }

    #[Override]
    public function supports(PrivacySubject $subject): bool
    {
        return $subject->model instanceof Model;
    }

    #[Override]
    public function export(PrivacySubject $subject): PrivacyExportSectionData
    {
        return new PrivacyExportSectionData($subject->model instanceof Model ? BuildLoginAuditPrivacyExportAction::run($subject->model) : []);
    }

    #[Override]
    public function erase(PrivacySubject $subject, PrivacyErasureMode $mode): PrivacyErasureReceiptData
    {
        // Records are deleted outright whichever mode is asked for: nothing has to be kept.
        $affectedRecords = $subject->model instanceof Model ? EraseLoginAuditPrivacyDataAction::run($subject->model) : 0;

        return new PrivacyErasureReceiptData(self::KEY, PrivacyErasureMode::Delete, $affectedRecords);
    }

    #[Override]
    public function retainsSuppressionMarker(): bool
    {
        return false;
    }
}
