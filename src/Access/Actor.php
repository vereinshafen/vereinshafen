<?php

namespace Vereinshafen\Core\Access;

use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Vereinshafen\Core\Security\PrincipalInterface;

/** Who acts, asked by every writing service. Nobody is refused by the checks. */
#[Autoconfigure(public: true)]
final readonly class Actor
{
    public function __construct(
        #[Autowire(service: 'vereinshafen.system_scope')]
        private SystemScope $scope,
        private Security $security,
        private RequestStack $requests,
        private AccessControl $accessControl,
    ) {
    }

    /** An open scope gives the system; then the logged-in account; then, on the command line without a request, the system; otherwise nobody. */
    public function principal(): ?PrincipalInterface
    {
        if ($this->scope->isOpen()) {
            return new SystemPrincipal();
        }
        $user = $this->security->getUser();
        if ($user instanceof PrincipalInterface) {
            return $user;
        }
        if ($this->requests->getMainRequest() === null && in_array(PHP_SAPI, ['cli', 'phpdbg'], true)) {
            return new SystemPrincipal();
        }

        return null;
    }

    /** @throws AccessDeniedException for nobody or an actor without the right ($areaId null: in any area) */
    public function require(string $right, ?int $areaId = null): PrincipalInterface
    {
        $principal = $this->principal() ?? throw new AccessDeniedException('Nobody is logged in.');
        if (!$this->accessControl->allows($principal, $right, $areaId)) {
            throw new AccessDeniedException(sprintf('The right "%s" is missing.', $right));
        }

        return $principal;
    }

    /** @throws AccessDeniedException unless the actor is the account with this key; the system is no account */
    public function requireOwn(string $principalKey): PrincipalInterface
    {
        $principal = $this->principal() ?? throw new AccessDeniedException('Nobody is logged in.');
        if ($principal instanceof SystemPrincipal || $principal->key() !== $principalKey) {
            throw new AccessDeniedException('This is not your own account.');
        }

        return $principal;
    }

    /** @throws AccessDeniedException unless the system acts */
    public function requireSystem(): SystemPrincipal
    {
        $principal = $this->principal();
        if (!$principal instanceof SystemPrincipal) {
            throw new AccessDeniedException('Only the system may do this.');
        }

        return $principal;
    }
}
