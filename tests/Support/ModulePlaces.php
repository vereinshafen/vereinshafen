<?php

namespace Vereinshafen\Core\Tests\Support;

/** What the running application reads or records for one module. */
final readonly class ModulePlaces
{
    /**
     * @param list<string>                $publicRoutes route names with the option `public`, attributed by the prefix `<id>_`, longest id first
     * @param array<string, list<string>> $sources      kind => origins on other servers, from the package's composer.json
     * @param list<string>                $styles       URLs of `module_styles` under `/assets/<id>/`
     * @param list<string>                $controllers  Stimulus controller names whose logical path starts with `<id>/`
     */
    public function __construct(public array $publicRoutes, public array $sources, public array $styles, public array $controllers)
    {
    }
}
