<?php

namespace Vereinshafen\Core\Security;

use Symfony\Bundle\FrameworkBundle\Controller\RedirectController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\UX\TwigComponent\ComponentFactory;
use Vereinshafen\Core\Access\NoRightNamedException;

/**
 * Refuses a page that names no right (SEC-05): a route must be public, carry
 * the option `login_only`, or have an `#[IsGranted]` on its controller class
 * or method that covers the request method and names a right. Runs after the
 * firewall, so a visitor is sent to /login first.
 */
#[AsEventListener(event: 'kernel.controller', priority: 20)]
final class RouteAccessListener
{
    /** Attributes that only ask for the login or for anything: they name no right. */
    private const array NOT_A_RIGHT = ['ROLE_USER', 'PUBLIC_ACCESS'];

    /** @var array<string, true>|null */
    private ?array $public = null;

    /** @var array<string, true>|null */
    private ?array $loginOnly = null;

    public function __construct(
        private readonly RouterInterface $router,
        private readonly LiveComponentAccessListener $components,
        #[Autowire(service: 'ux.twig_component.component_factory')]
        private readonly ComponentFactory $factory,
        #[Autowire('%kernel.cache_dir%')]
        private readonly string $cacheDir,
    ) {
    }

    public function __invoke(ControllerEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }
        $request = $event->getRequest();
        $name = $request->attributes->get('_route');
        if ($name === 'ux_live_component') {
            // Also the batch of actions: its sub-requests are no main requests.
            $this->components->check($this->factory->metadataFor((string) $request->attributes->get('_live_component')));

            return;
        }
        if (!is_string($name) || isset($this->public()[$name]) || isset($this->loginOnly()[$name])) {
            return;
        }
        if ($request->attributes->get('_controller') === RedirectController::class . '::urlRedirectAction') {
            return;
        }

        $method = $request->getMethod();
        foreach ($event->getAttributes(IsGranted::class) as $attribute) {
            if ($attribute->methods !== [] && !in_array($method, $attribute->methods, true)) {
                continue;
            }
            if (self::countsAsRight($attribute)) {
                return;
            }
        }

        throw NoRightNamedException::forRoute($name);
    }

    /** An `#[IsGranted]` that names a right and not just the login or anything. */
    public static function countsAsRight(IsGranted $attribute): bool
    {
        return !is_string($attribute->attribute) || (!str_starts_with($attribute->attribute, 'IS_') && !in_array($attribute->attribute, self::NOT_A_RIGHT, true));
    }

    /** @return array<string, true> */
    private function public(): array
    {
        return $this->public ??= $this->names('public');
    }

    /** @return array<string, true> */
    private function loginOnly(): array
    {
        return $this->loginOnly ??= $this->names('login_only');
    }

    /** @return array<string, true> */
    private function names(string $option): array
    {
        $file = PublicRoutesCacheWarmer::file($this->cacheDir, $option);
        $names = is_file($file) ? include $file : null;

        return is_array($names) ? $names : PublicRoutesCacheWarmer::collect($this->router, $option);
    }
}
