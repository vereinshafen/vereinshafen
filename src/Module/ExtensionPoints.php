<?php

namespace Vereinshafen\Core\Module;

/** The extension points of the module interface that exist; the developer handbook has a heading for each. */
final class ExtensionPoints
{
    /**
     * @return array<string, string> extension point => heading in docs/dev/
     */
    public static function all(): array
    {
        return [
            'route-option-public' => 'Öffentliche Routen',
            'rights' => 'Rechte und Zugriffsprüfungen',
            'lists' => 'Listen',
            'menu' => 'Menü',
            'slots' => 'Slots',
            'dashboard-widgets' => 'Widgets der Übersicht',
            'settings-cards' => 'Einstellungskarten',
            'form-extensions' => 'Formularerweiterungen',
            'module-styles' => 'Stylesheets von Modulen',
            'mail-templates' => 'Mail-Vorlagen',
            'mail-sending' => 'Mail senden',
            'file-storage' => 'Dateien speichern',
            'messages' => 'Nachrichten im Hintergrund',
            'scheduled-tasks' => 'Geplante Aufgaben',
            'import-formats' => 'Importformate',
            'script-sources' => 'Skripte und fremde Server',
        ];
    }
}
