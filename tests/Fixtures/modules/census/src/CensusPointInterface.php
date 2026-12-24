<?php

namespace Vereinshafen\Fixture\Census;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/** An interface whose services the module gathers by a tag of its own. */
#[AutoconfigureTag('census.point')]
interface CensusPointInterface
{
}
