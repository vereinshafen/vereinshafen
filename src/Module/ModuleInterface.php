<?php

namespace Vereinshafen\Core\Module;

use Symfony\Component\HttpKernel\Bundle\BundleInterface;
use Vereinshafen\Core\Access\Right;
use Vereinshafen\Core\Mail\MailTemplateDefinition;

/** The manifest of a module. */
interface ModuleInterface
{
    /** [a-z][a-z0-9_]* */
    public function id(): string;

    /** Translation key in the domain of the module. */
    public function name(): string;

    /** Translation key in the domain of the module. */
    public function description(): string;

    public function version(): string;

    /** @return class-string<BundleInterface> */
    public function bundle(): string;

    /** @return list<string> */
    public function requires(): array;

    /** @return list<string> */
    public function optional(): array;

    /** @return list<Right> */
    public function rights(): array;

    /** @return list<MailTemplateDefinition> */
    public function mailTemplates(): array;
}
