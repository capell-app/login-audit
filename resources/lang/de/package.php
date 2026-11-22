<?php

declare(strict_types=1);

return [
    'description' => 'Login Audit erfasst Anmeldungen, fehlgeschlagene Anmeldungen, Abmeldungen sowie Metadaten zu Administrator- und Benutzeraktivitäten für Capell-Benutzer.',
    'health' => [
        'user_model' => [
            'label' => 'Login Audit: Benutzermodell erfasst Authentifizierungsereignisse',
            'ready' => 'Das konfigurierte Benutzermodell enthält die Protokollierung der Authentifizierung.',
            'not_ready' => 'Das konfigurierte Benutzermodell erfasst weder Anmeldungen noch fehlgeschlagene Anmeldeversuche.',
            'remediation' => 'Fügen Sie Rappasoft\\LaravelAuthenticationLog\\Traits\\AuthenticationLoggable zum konfigurierten User-Modell hinzu und prüfen Sie anschließend eine Anmeldung sowie einen fehlgeschlagenen Passwortversuch für ein bestehendes Konto.',
        ],
        'capture_configuration' => [
            'label' => 'Login Audit: Erfassungseinstellungen gültig',
            'ready' => 'Die Erfassung des Authentifizierungsprotokolls des Anbieters ist so konfiguriert, dass sie in die Login-Audit-Tabelle schreibt.',
            'not_ready' => 'Die Erfassung des Authentifizierungsprotokolls des Anbieters ist nicht für die Login-Audit-Tabelle konfiguriert.',
            'remediation' => 'Stellen Sie sicher, dass LoginAuditServiceProvider authentication-log.table_name und die Listener-Konfiguration aus login-audit.php zuordnet.',
        ],
    ],
];
