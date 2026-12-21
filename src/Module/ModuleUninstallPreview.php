<?php

namespace Vereinshafen\Core\Module;

/** What uninstalling a module deletes; shown on the confirmation page. */
final readonly class ModuleUninstallPreview
{
    /**
     * @param list<string> $tables        the tables <id>__*, its migration record included, sorted
     * @param int          $rights        rows of core__role_right with a right of the module
     * @param int          $mailTemplates adapted mail templates of the module
     * @param int          $settings      rows of core__setting named <id>.*
     * @param int          $files         stored files of owner <id> not attached to a mail
     * @param list<string> $folders       the folders of its package in <data dir>/modules/ (names)
     */
    public function __construct(
        public string $id,
        public string $name,
        public array $tables,
        public int $rights,
        public int $mailTemplates,
        public int $settings,
        public int $files,
        public array $folders,
    ) {
    }
}
