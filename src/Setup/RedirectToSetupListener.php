<?php

namespace Vereinshafen\Core\Setup;

use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Vereinshafen\Core\Security\AdminRepository;

/** While no administrator exists, every page leads to the setup. */
#[AsEventListener(event: 'kernel.request', priority: 64)]
final class RedirectToSetupListener
{
    private const array OPEN = ['/setup', '/assets/', '/_wdt', '/_profiler', '/_error'];

    public function __construct(
        private readonly AdminRepository $admins,
        #[Autowire(service: 'cache.app')]
        private readonly CacheItemPoolInterface $cache,
    ) {
    }

    public function __invoke(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }
        $path = $event->getRequest()->getPathInfo();
        foreach (self::OPEN as $open) {
            if ($path === $open || str_starts_with($path, rtrim($open, '/') . '/')) {
                return;
            }
        }

        $item = $this->cache->getItem('core.admin_exists');
        if ($item->isHit()) {
            return;
        }
        if ($this->admins->exists()) {
            $this->cache->save($item->set(true));

            return;
        }
        $event->setResponse(new RedirectResponse('/setup'));
    }
}
