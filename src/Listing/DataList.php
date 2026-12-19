<?php

namespace Vereinshafen\Core\Listing;

use Symfony\Component\PropertyAccess\PropertyAccessorInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveArg;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\DefaultActionTrait;
use Symfony\UX\LiveComponent\Metadata\UrlMapping;

/**
 * A searchable, sortable, paged table of one registered list. Only the list
 * name is a prop; the definition is resolved from the registry on every request.
 */
#[AsLiveComponent('Core:DataList', template: 'components/Core/DataList.html.twig')]
final class DataList
{
    use DefaultActionTrait;

    #[LiveProp]
    public string $list = '';

    #[LiveProp(writable: true, url: new UrlMapping(as: 'q'), onUpdated: 'resetPage')]
    public string $search = '';

    #[LiveProp(writable: true, url: true, onUpdated: 'resetPage')]
    public string $sort = '';

    #[LiveProp(writable: true, url: true)]
    public int $page = 1;

    private ?ListPage $result = null;

    public function __construct(
        private readonly ListRegistry $registry,
        private readonly ListQuery $query,
        private readonly AuthorizationCheckerInterface $authorization,
        private readonly PropertyAccessorInterface $propertyAccessor,
    ) {
    }

    /** @throws AccessDeniedException when the principal may not see the list */
    public function getDefinition(): ListDefinition
    {
        $provider = $this->registry->get($this->list);
        if (!$this->authorization->isGranted($provider->access())) {
            throw new AccessDeniedException();
        }

        return $provider->definition();
    }

    public function getResult(): ListPage
    {
        $provider = $this->registry->get($this->list);
        $definition = $this->getDefinition();

        return $this->result ??= $this->query->fetch($definition, $provider->queryBuilder(), $this->search, $this->sort, $this->page);
    }

    public function value(object $row, Column $column): mixed
    {
        return $this->propertyAccessor->getValue($row, $column->property ?? $column->name);
    }

    public function link(object $row): ?string
    {
        return $this->getDefinition()->rowLink?->__invoke($row);
    }

    /** A new search or sort starts on the first page. */
    public function resetPage(): void
    {
        $this->page = 1;
    }

    #[LiveAction]
    public function sortBy(#[LiveArg] string $column): void
    {
        $this->sort = $this->getResult()->sort === $column ? '-' . $column : $column;
        $this->page = 1;
        $this->result = null;
    }

    #[LiveAction]
    public function goToPage(#[LiveArg] int $page): void
    {
        $this->page = $page;
        $this->result = null;
    }
}
