<?php

namespace Vereinshafen\Finance;

use Symfony\Component\DependencyInjection\ContainerBuilder;
use Vereinshafen\Core\Module\AbstractModuleBundle;
use Vereinshafen\Finance\Account\AccountKindPass;

final class FinanceBundle extends AbstractModuleBundle
{
    public function build(ContainerBuilder $container): void
    {
        parent::build($container);
        $container->addCompilerPass(new AccountKindPass());
    }
}
