<?php

namespace Vereinshafen\Core\Security;

use ReflectionClass;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\UX\TwigComponent\ComponentMetadata;
use Symfony\UX\TwigComponent\Event\PreMountEvent;
use Vereinshafen\Core\Access\LoginOnly;
use Vereinshafen\Core\Access\NoRightNamedException;

/**
 * Refuses a Live Component that names no right (SEC-06): its class carries an
 * `#[IsGranted]` with a right, held by the account, or `#[LoginOnly]`.
 * Checked for the component's own requests (by RouteAccessListener) and for
 * every first render (PreMountEvent).
 */
final class LiveComponentAccessListener
{
    public function __construct(private readonly AuthorizationCheckerInterface $authorization)
    {
    }

    #[AsEventListener]
    public function onPreMount(PreMountEvent $event): void
    {
        $metadata = $event->getMetadata();
        if ($metadata !== null && $metadata->get('live')) {
            $this->check($metadata);
        }
    }

    /**
     * @throws NoRightNamedException when the class names no right
     * @throws AccessDeniedException when the account does not hold it
     */
    public function check(ComponentMetadata $metadata): void
    {
        $class = new ReflectionClass($metadata->getClass());
        if ($class->getAttributes(LoginOnly::class) !== []) {
            return;
        }

        $named = false;
        foreach ($class->getAttributes(IsGranted::class) as $attribute) {
            $granted = $attribute->newInstance();
            if (!RouteAccessListener::countsAsRight($granted)) {
                continue;
            }
            $named = true;
            if (!$this->authorization->isGranted($granted->attribute)) {
                throw new AccessDeniedException(sprintf('The Live Component "%s" needs a right the account does not hold.', $metadata->getName()));
            }
        }
        if (!$named) {
            throw NoRightNamedException::forComponent($metadata->getName());
        }
    }
}
