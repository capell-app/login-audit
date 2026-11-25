<?php

declare(strict_types=1);

return [
    'description' => 'Login Audit erfasst Anmeldungen, fehlgeschlagene Anmeldungen, Abmeldungen sowie Metadaten zu Administrator- und Benutzeraktivitäten für Capell-Benutzer.',
    'health' => [
        'user_model' => [
            'label' => 'Login Audit: Benutzermodell erfasst Authentifizierungsereignisse',
            'ready' => 'Anmeldungen und fehlgeschlagene Anmeldeversuche werden für das konfigurierte Benutzermodell erfasst.',
            'not_ready' => 'Das konfigurierte Benutzermodell ist kein Eloquent-Modell, daher können weder Anmeldungen noch fehlgeschlagene Anmeldeversuche dafür erfasst werden.',
            'remediation' => 'Setzen Sie auth.providers.users.model auf ein Eloquent-Benutzermodell und prüfen Sie anschließend eine Anmeldung sowie einen fehlgeschlagenen Passwortversuch für ein bestehendes Konto.',
        ],
        'capture_configuration' => [
            'label' => 'Login Audit: Erfassungseinstellungen gültig',
            'ready' => 'Die Erfassung des Authentifizierungsprotokolls des Anbieters ist so konfiguriert, dass sie in die Login-Audit-Tabelle schreibt.',
            'not_ready' => 'Die Erfassung des Authentifizierungsprotokolls des Anbieters ist nicht für die Login-Audit-Tabelle konfiguriert.',
            'remediation' => 'Stellen Sie sicher, dass LoginAuditServiceProvider authentication-log.table_name und die Listener-Konfiguration aus login-audit.php zuordnet.',
        ],
        'hash_secret_rotation' => [
            'label' => 'Login Audit: Rotation des Hash-Geheimnisses',
            'none' => 'Es ist kein vorheriges Hash-Geheimnis konfiguriert.',
            'in_use' => ':count vorherige(s) Hash-Geheimnis(se) konfiguriert. :rows aufbewahrte Zeile(n) hängen möglicherweise noch davon ab; die Aufbewahrungsbereinigung sollte die letzte bis :date entfernen.',
            'removable' => ':count vorherige(s) Hash-Geheimnis(se) konfiguriert, und keine aufbewahrte Zeile hängt mehr davon ab.',
            'remediation' => 'Führen Sie php artisan login-audit:hash-secrets aus. Sobald der Befehl meldet, dass die vorherigen Geheimnisse entfernt werden können, löschen Sie CAPELL_LOGIN_AUDIT_PREVIOUS_HASH_SECRETS und erstellen Sie den Konfigurations-Cache neu.',
            'missing_secret' => 'Es ist kein Hash-Geheimnis für Login Audit gesetzt: Weder CAPELL_LOGIN_AUDIT_HASH_SECRET noch APP_KEY hat einen Wert, daher können keine Anmeldeereignisse erfasst werden.',
            'missing_secret_remediation' => 'Setzen Sie CAPELL_LOGIN_AUDIT_HASH_SECRET (oder APP_KEY) und erstellen Sie den Konfigurations-Cache neu.',
        ],
    ],
    'hash_secrets' => [
        'app_key_fallback' => 'Das Hash-Geheimnis greift auf APP_KEY zurück: Eine Rotation von APP_KEY rotiert es ebenfalls. Behalten Sie den alten APP_KEY in APP_PREVIOUS_KEYS oder CAPELL_LOGIN_AUDIT_PREVIOUS_HASH_SECRETS, bis keine Zeile mehr davon abhängt.',
        'not_migrated' => 'Die Login-Audit-Tabelle hat noch keine Spalte hash_key_id. Führen Sie die Migrationen aus, bevor Sie die Rotation des Hash-Geheimnisses prüfen.',
        'previous_count' => 'Konfigurierte vorherige Hash-Geheimnisse: :count',
        'rows_under_previous' => 'Mit einem vorherigen Geheimnis geschriebene Zeilen: :count',
        'rows_unknown' => 'Vor der Erfassung von Schlüsselkennungen geschriebene Zeilen (Geheimnis unbekannt): :count',
        'none_configured' => 'Es ist kein vorheriges Hash-Geheimnis konfiguriert; es gibt nichts zu entfernen.',
        'removable' => 'Keine aufbewahrte Zeile hängt von einem vorherigen Hash-Geheimnis ab. Entfernen Sie CAPELL_LOGIN_AUDIT_PREVIOUS_HASH_SECRETS (und einen nur dafür behaltenen alten APP_KEY) und erstellen Sie den Konfigurations-Cache neu.',
        'still_needed' => 'Behalten Sie die vorherigen Hash-Geheimnisse: :rows aufbewahrte Zeile(n) hängen möglicherweise davon ab. Bei :days Tagen Aufbewahrung sollte die Bereinigung die letzte bis :date entfernen; führen Sie diesen Befehl dann erneut aus.',
    ],
];
