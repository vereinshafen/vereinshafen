<?php

namespace Vereinshafen\Core\Listing;

use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\PropertyAccess\PropertyAccessorInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveArg;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\Attribute\PostHydrate;
use Symfony\UX\LiveComponent\Attribute\PreDehydrate;
use Symfony\UX\LiveComponent\DefaultActionTrait;
use Symfony\UX\LiveComponent\Metadata\UrlMapping;
use Symfony\UX\TwigComponent\Attribute\PostMount;
use Vereinshafen\Core\Access\LoginOnly;

/**
 * A searchable, sortable, paged table of one registered list. Only the list
 * name is a prop; the definition is resolved from the registry on every request.
 */
#[AsLiveComponent('Core:DataList', template: 'components/Core/DataList.html.twig')]
#[LoginOnly]
final class DataList
{
    use DefaultActionTrait;

    #[LiveProp]
    public string $list = '';

    /** @var array<array-key, mixed> filter name => chosen value; checked against the definition on every use */
    #[LiveProp(writable: true, url: true, )]
    public array $filters = [];

    #[LiveProp(writable: true, url: new UrlMapping(as: 'q'))]
    public string $search = '';

    #[LiveProp(writable: true, url: true)]
    public string $sort = '';

    #[LiveProp(writable: true, url: true)]
    public int $page = 1;

    /** @var list<string> ids of the ticked rows of the page, as strings; never in the address */
    #[LiveProp(writable: true)]
    public array $selected = [];

    /** "All hits" was chosen; only holds while the whole page is still ticked. */
    #[LiveProp]
    public bool $allHits = false;

    /** @var array<string, mixed> search, effective sort, active filters and page of the last answer */
    #[LiveProp]
    public array $scope = [];

    /** The address the bulk POST returns to; set on the first mount. */
    #[LiveProp]
    public string $returnPath = '';

    private ?ListPage $result = null;

    private ?ListDefinition $definition = null;

    public function __construct(
        private readonly ListRegistry $registry,
        private readonly ListQuery $query,
        private readonly AuthorizationCheckerInterface $authorization,
        private readonly PropertyAccessorInterface $propertyAccessor,
        private readonly FormFactoryInterface $formFactory,
        private readonly RequestStack $requestStack,
    ) {
    }

    /** @throws AccessDeniedException when the principal may not see the list */
    public function getDefinition(): ListDefinition
    {
        if ($this->definition !== null) {
            return $this->definition;
        }
        $provider = $this->registry->get($this->list);
        if (!$this->authorization->isGranted($provider->access())) {
            throw new AccessDeniedException();
        }

        return $this->definition = $provider->definition();
    }

    /** @return array<string, string> */
    public function getActiveFilters(): array
    {
        return $this->getDefinition()->activeFilters($this->filters);
    }

    #[PreDehydrate]
    public function dropEmptyFilters(): void
    {
        $this->filters = array_filter($this->filters, static fn(mixed $value): bool => $value !== '');
    }

    public function getResult(): ListPage
    {
        $provider = $this->registry->get($this->list);
        $definition = $this->getDefinition();

        if ($this->result === null) {
            $this->result = $this->query->fetch($definition, $provider->queryBuilder(), $this->search, $this->sort, $this->page, $this->filters);
            $definition->loadRows?->__invoke($this->result->rows);
        }

        return $this->result;
    }

    public function value(object $row, Column $column): mixed
    {
        if ($column->value !== null) {
            return ($column->value)($row);
        }

        return $this->propertyAccessor->getValue($row, $column->property ?? $column->name);
    }

    public function link(object $row): ?string
    {
        return $this->getDefinition()->rowLink?->__invoke($row);
    }

    #[PostMount]
    public function rememberReturnPath(): void
    {
        // The order select must hold a value of its own; without one the browser reports its first option as a change.
        if ($this->sort === '') {
            $this->sort = $this->getDefinition()->defaultSort;
        }
        if ($this->returnPath === '') {
            $this->returnPath = $this->requestStack->getMainRequest()?->getPathInfo() ?? '';
        }
    }

    /** The page the bulk POST returns to: the path of the mount with the current search, order, filters and page. */
    public function getReturnUrl(): string
    {
        $result = $this->getResult();
        $query = array_filter([
            'q' => trim($this->search),
            'sort' => $this->sort,
            'filters' => $this->getActiveFilters(),
            'page' => $result->page > 1 ? $result->page : '',
        ], static fn(mixed $value): bool => $value !== '' && $value !== []);

        return $this->returnPath . ($query === [] ? '' : '?' . http_build_query($query));
    }

    /** A new search, order or filter starts on the first page and clears the selection; a new page clears it. */
    #[PostHydrate]
    public function checkScope(): void
    {
        if ($this->scope === []) {
            return;
        }
        $now = $this->currentScope();
        $before = $this->scope;
        unset($now['page'], $before['page']);
        if ($now !== $before) {
            $this->page = 1;
            $this->clearSelection();
        } elseif ($this->currentScope() !== $this->scope) {
            $this->clearSelection();
        }
    }

    #[PreDehydrate]
    public function rememberScope(): void
    {
        $this->scope = $this->currentScope();
    }

    /** @return array<string, mixed> */
    private function currentScope(): array
    {
        $definition = $this->getDefinition();
        $column = $definition->column(ltrim($this->sort, '-'));
        $filters = $this->getActiveFilters();
        ksort($filters);

        return [
            'search' => trim($this->search),
            'sort' => $column !== null && $column->sortable ? $this->sort : $definition->defaultSort,
            'filters' => $filters,
            'page' => $this->page,
        ];
    }

    private function clearSelection(): void
    {
        $this->selected = [];
        $this->allHits = false;
    }

    /** The bulk action, only for a principal holding its right. */
    public function getBulk(): ?BulkAction
    {
        $bulk = $this->getDefinition()->bulk;

        return $bulk !== null && $this->authorization->isGranted($bulk->right) ? $bulk : null;
    }

    public function getBulkForm(): ?FormView
    {
        $bulk = $this->getBulk();
        if ($bulk === null) {
            return null;
        }

        return $this->formFactory->createNamed('bulk', $bulk->formType, null, [
            'csrf_protection' => true,
            'csrf_token_id' => 'list-bulk-' . $this->list,
        ] + $bulk->formOptions)->createView();
    }

    public function isRowSelected(object $row): bool
    {
        return in_array((string) $this->propertyAccessor->getValue($row, 'id'), $this->selected, true);
    }

    /** Every row of the page is ticked. */
    public function isPageSelected(): bool
    {
        foreach ($this->getResult()->rows as $row) {
            if (!$this->isRowSelected($row)) {
                return false;
            }
        }

        return $this->getResult()->rows !== [];
    }

    public function isAllHitsChosen(): bool
    {
        return $this->allHits && $this->isPageSelected();
    }

    public function getSelectedCount(): int
    {
        return $this->isAllHitsChosen() ? $this->getResult()->total : count($this->selected);
    }

    #[LiveAction]
    public function selectAllHits(): void
    {
        $this->allHits = $this->isPageSelected();
    }

    #[LiveAction]
    public function sortBy(#[LiveArg] string $column): void
    {
        $this->sort = $this->getResult()->sort === $column ? '-' . $column : $column;
        $this->page = 1;
        $this->result = null;
        $this->clearSelection();
    }

    #[LiveAction]
    public function goToPage(#[LiveArg] int $page): void
    {
        $this->page = $page;
        $this->result = null;
        $this->clearSelection();
    }
}
