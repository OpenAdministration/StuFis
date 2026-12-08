<?php

return [
    'headline' => 'Einstellungen',
    'sub-headline' => 'Anwendungsweite Konfiguration verwalten',
    'saved' => 'Einstellungen gespeichert.',
    'save-button' => 'Speichern',

    'groups' => [
        'general' => 'Allgemein',
        'project' => 'Projekte',
        'budget' => 'Haushaltsplan',
        'committees' => 'Organisationen',
        'features' => 'Funktionen',
    ],

    'mail-domain' => [
        'label' => 'Mail-Domain',
        'description' => 'Domain, die an reine Projekt-Mail-Aliase angehängt wird.',
    ],
    'description-min' => [
        'label' => 'Mindestlänge der Projektbeschreibung',
        'description' => 'Mindestanzahl sichtbarer Zeichen (HTML wird ignoriert). 0 deaktiviert die Untergrenze.',
    ],
    'description-max' => [
        'label' => 'Maximallänge der Projektbeschreibung',
        'description' => 'Maximalanzahl sichtbarer Zeichen (HTML wird ignoriert). -1 deaktiviert die Obergrenze.',
        'invalid' => 'Die Maximallänge muss -1 (unbegrenzt) oder mindestens so groß wie die Mindestlänge sein.',
    ],
    'protocol-active' => [
        'label' => 'Ergänzender-Link anzeigen',
        'description' => 'Blendet das Ergänzender-Link-Feld im Projektformular ein.',
    ],
    'protocol-label' => [
        'label' => 'Beschriftung des Ergänzenden-Links',
    ],
    'receipt-max-size' => [
        'label' => 'Maximale Größe eines Belegs in Abrechnungen (MB)',
        'description' => 'Gilt pro Datei, höchstens :max. Liegt die PHP-Einstellung der Instanz (upload_max_filesize/post_max_size) darunter, greift diese. Große Belege verlängern die Erzeugung des Belege-PDFs.',
    ],
    'utilization-warning' => [
        'label' => 'Warnschwelle (%)',
        'description' => 'Liegt Gebucht bzw. Beschlossen eines Titels über diesem Anteil vom Plan, wird der Wert gelb markiert. Mindestens 100.',
        'invalid' => 'Die Warnschwelle muss mindestens 100 % betragen.',
    ],
    'utilization-critical' => [
        'label' => 'Kritische Schwelle (%)',
        'description' => 'Über diesem Anteil vom Plan wird die Markierung rot. Muss über der Warnschwelle liegen.',
        'invalid' => 'Die kritische Schwelle muss über der Warnschwelle liegen.',
    ],
    'utilization-expense' => [
        'label' => 'Überschreitungen bei Ausgaben markieren',
        'description' => 'Markiert Ausgabetitel, deren Gebucht bzw. Beschlossen über den Schwellen liegt.',
    ],
    'utilization-income' => [
        'label' => 'Überschreitungen bei Einnahmen markieren',
        'description' => 'Markiert auch Einnahmetitel, deren Gebucht bzw. Beschlossen über den Schwellen liegt, etwa um Abweichungen vom Plan sichtbar zu machen.',
    ],
    'committee-mode' => [
        'label' => 'Organisations-Modus',
        'description' => 'Wie Organisationen für Nutzer aufgelöst werden.',
        'options' => [
            'filter' => 'Filtern (Schnittmenge aus Login-Provider und Liste)',
            'all' => 'Statische Organisationen (ignoriert Login Provider, für alle User die gleichen Gremien)',
            'raw' => 'Ungefiltert (ignoriert Liste, reicht Login-Provider direkt durch)',
        ],
    ],
    'committee-data' => [
        'label' => 'Organisationen Liste',
        'description' => 'Ein Organisation pro Zeile.',
    ],
    'tax-active' => [
        'label' => 'Umsatzsteuer aktivieren',
        'description' => 'Schaltet die Umsatzsteuer-Funktion (USt-Titel) im Haushaltsplan frei.',
    ],
    'tax-rates' => [
        'label' => 'Steuersätze',
        'description' => 'Für jeden Steuersatz legt „Umsatzsteuer-Titel hinzufügen“ einen Titel an. Entfernen oder Ändern wirkt sich nicht auf bereits angelegte Umsatzsteuer-Titel aus.',
        'new' => 'z. B. 7',
        'add' => 'Hinzufügen',
        'remove' => 'Entfernen',
        'empty' => 'Noch keine Steuersätze hinterlegt.',
        'duplicate' => 'Dieser Steuersatz ist bereits in der Liste.',
        'attribute' => 'Steuersatz',
        'last' => 'Mindestens ein Steuersatz muss bleiben.',
        'required' => 'Bitte mindestens einen Steuersatz hinterlegen.',
    ],
    'datev' => [
        'label' => 'DATEV-Export anzeigen',
        'description' => 'Zeigt den DATEV-Export-Button in der Haushaltsplan-Ansicht.',
    ],

    'legal-bases' => [
        'heading' => 'Rechtsgrundlagen',
        'description' => 'Auswählbare Rechtsgrundlagen im Projektformular. Der Slug ist die gespeicherte Kennung und kann nach dem Anlegen nicht mehr geändert werden.',
        'add' => 'Hinzufügen',
        'remove' => 'Entfernen',
        'reorder' => 'Zum Sortieren ziehen',
        'empty' => 'Noch keine Rechtsgrundlagen angelegt.',
        'in-use' => 'Diese Rechtsgrundlage wird noch von Projekten verwendet und kann nicht gelöscht werden. Bitte stattdessen deaktivieren.',
        'slug' => 'Slug',
        'label' => 'Bezeichnung',
        'label-additional' => 'Beschriftung des Zusatzfeldes',
        'placeholder' => 'Platzhalter des Zusatzfeldes',
        'hint-text' => 'Hinweistext',
        'active' => 'Aktiv',
    ],
];
