<?php

namespace Vereinshafen\Core\Mail;

use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/** The SMTP delivery is the default; a module's alias of MailTransportFactoryInterface replaces it. */
final class DefaultMailTransportPass implements CompilerPassInterface
{
    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasAlias(MailTransportFactoryInterface::class)) {
            $container->setAlias(MailTransportFactoryInterface::class, SmtpTransportFactory::class);
        }
    }
}
