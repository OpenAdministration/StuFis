<?php

return [
    '401.title' => 'Nicht freigeschaltet',
    '401.subtitle' => 'Dein Konto ist nicht für StuFiS freigeschaltet. Bitte melde dich ab und ggf. mit einem berechtigten Konto wieder an.',

    '404.title' => 'Diese Seite existiert nicht :(',
    '404.subtitle' => 'Sorry! Wir konnten die Seite leider nicht finden...',

    '420.title' => 'Anforderungsfehler',
    '420.subtitle' => 'Das zugehörige Projekt hat keinen Projektposten welchem ein Haushaltstitel zugeordnet ist. Die/der Haushaltsverantwortliche*r muss ihn eintragen.',

    '413.title' => 'Dateien zu groß',
    '413.subtitle' => 'Die gesendeten Dateien sind zusammen größer, als der Server in einem Schritt annimmt. Bitte gehe zurück, lade die Dateien einzeln hoch und speichere zwischendurch.',

    'upload.title' => 'Datei zu groß',
    'upload.hint' => 'Nur :types, höchstens :size pro Datei.',
    'upload.file-too-large' => 'Die Datei „:name“ ist zu groß, erlaubt sind höchstens :size pro Datei. Bitte teile das Dokument auf mehrere Belege auf.',
    'upload.request-too-large' => 'Die ausgewählten Dateien sind zusammen zu groß, um sie in einem Schritt zu speichern (höchstens :size). Bitte lade die Belege einzeln hoch und speichere zwischendurch.',
    'upload.wrong-type' => 'Die Datei „:name“ hat kein erlaubtes Format. Erlaubt ist: :types.',

    '500.title' => 'Serverfehler',
    '500.subtitle' => 'Es ist leider ein Serverfehler aufgetreten.',

    '503.title' => 'Wartungsarbeiten',
    '503.subtitle' => 'StuFiS wird gerade aktualisiert und ist deshalb für kurze Zeit nicht erreichbar. Nach dem Update kannst du StuFiS wie gewohnt nutzen.',
    '503.retry' => 'Diese Seite lädt sich automatisch neu, sobald StuFiS wieder verfügbar ist.',

    'back-link' => 'Zurück',
    'logout' => 'Abmelden',
    'doc-link.title' => 'Dokumentation',
    'doc-link.subtitle' => 'Lies unser Benutzer*innen Handbuch für mehr Infos',
    'blog-link.title' => 'Blog und News',
    'blog-link.subtitle' => 'Lies den StuFis-Blog mit den neusten Updates',
    'flux-editor-malicious-html' => 'Fehlerhafte HTML-Tags',
    'description-too-short' => 'Die Beschreibung muss mindestens :min Zeichen lang sein.',
    'description-too-long' => 'Die Beschreibung darf höchstens :max Zeichen lang sein.',
    'one-money-has-to-be-zero' => 'Posten :position ist entweder eine Einnahme oder eine Ausgabe – genau eines der beiden Felder muss 0 € betragen.',
    'negative-money' => 'Der Betrag in Posten :position darf nicht negativ sein.',
    'money.format' => 'Bitte einen Betrag wie 1.234,56 € eingeben.',
    'money.min' => 'Der Betrag darf nicht kleiner als :min sein.',
    'money.max' => 'Der Betrag darf nicht größer als :max sein.',
    'attachment-contains-macros' => 'Anhänge dürfen keine Makros enthalten. Bitte entferne die Makros oder lade das Dokument ohne Makros (bzw. als PDF) hoch.',
    'attachment-content-mismatch' => 'Der Inhalt des Anhangs passt nicht zur angegebenen Dateiendung. Bitte lade eine gültige Datei im passenden Format hoch.',
];
