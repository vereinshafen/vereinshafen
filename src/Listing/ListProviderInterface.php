<?php

namespace Vereinshafen\Core\Listing;

use Doctrine\ORM\QueryBuilder;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AutoconfigureTag('vereinshafen.list')]
interface ListProviderInterface
{
    /** For example "core.areas". */
    public static function name(): string;

    /** The attribute for is_granted, for example "ROLE_ADMIN". */
    public function access(): string;

    public function definition(): ListDefinition;

    /** Selects the row entities under one root alias. */
    public function queryBuilder(): QueryBuilder;
}
