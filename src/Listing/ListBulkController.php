<?php

namespace Vereinshafen\Core\Listing;

use InvalidArgumentException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

final class ListBulkController extends AbstractController
{
    public function __construct(
        private readonly ListRegistry $registry,
        private readonly ListQuery $query,
        private readonly FormFactoryInterface $formFactory,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('/system/lists/{name}/bulk', name: 'core_list_bulk', requirements: ['name' => '[a-z][a-z0-9_.-]*'], methods: ['POST'], options: ['login_only' => true])]
    public function bulk(string $name, Request $request): RedirectResponse
    {
        try {
            $list = $this->registry->get($name);
        } catch (ListNotFoundException) {
            throw $this->createNotFoundException();
        }
        $definition = $list->definition();
        $action = $definition->bulk;
        if ($action === null) {
            throw $this->createNotFoundException();
        }
        $this->denyAccessUnlessGranted($list->access());
        $this->denyAccessUnlessGranted($action->right);

        $return = $request->request->getString('return');
        $parts = parse_url($return);
        $local = str_starts_with($return, '/') && !str_starts_with($return, '//') && !str_contains($return, '\\')
            && preg_match('/[\x00-\x1f\x7f]/', $return) !== 1
            && $parts !== false && !isset($parts['scheme']) && !isset($parts['host']);
        $target = $local ? $return : '/';

        $form = $this->formFactory->createNamed('bulk', $action->formType, null, [
            'csrf_protection' => true,
            'csrf_token_id' => 'list-bulk-' . $name,
        ] + $action->formOptions);
        $form->handleRequest($request);
        $selection = $this->selection($list, $request);
        if (!$form->isSubmitted() || !$form->isValid() || $selection->ids() === []) {
            $this->addFlash('danger', $this->translator->trans('list.bulk.invalid', [], 'core'));

            return $this->redirect($target, 303);
        }

        try {
            $result = ($action->handler)($selection, $form->getData());
        } catch (InvalidArgumentException) {
            $this->addFlash('danger', $this->translator->trans('list.bulk.invalid', [], 'core'));

            return $this->redirect($target, 303);
        }
        $this->addFlash('success', $this->translator->trans($action->changedKey, ['%count%' => $result->changed], $definition->domain));
        if ($result->leftOut !== []) {
            $reasons = [];
            foreach ($result->leftOut as $label => $count) {
                $reasons[] = $label . ' ' . $count;
            }
            $this->addFlash('warning', $this->translator->trans($action->leftOutKey, [
                '%count%' => array_sum($result->leftOut),
                '%reasons%' => implode(', ', $reasons),
            ], $definition->domain));
        }

        return $this->redirect($target, 303);
    }

    private function selection(ListProviderInterface $list, Request $request): ListSelection
    {
        if ($request->request->getBoolean('all')) {
            return new ListSelection($list, $this->query, null, $request->request->getString('q'), $request->request->all('filters'));
        }
        $ids = [];
        foreach ($request->request->all('ids') as $id) {
            if (is_string($id) && ctype_digit($id)) {
                $ids[] = (int) $id;
            }
        }

        return new ListSelection($list, $this->query, $ids);
    }
}
