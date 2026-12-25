<?php

namespace Vereinshafen\Core\Dashboard;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Vereinshafen\Core\Security\PrincipalInterface;

final class DashboardController extends AbstractController
{
    public function __construct(private readonly DashboardLayout $layout)
    {
    }

    #[Route('/', name: 'core_dashboard', options: ['login_only' => true])]
    public function dashboard(Request $request): Response
    {
        $key = $this->principalKey();
        $cards = [];
        $boxes = [];
        $shown = $this->layout->shown($key);
        foreach ($shown as $rendered) {
            if ($rendered->widget->size() === DashboardWidgetSize::Card) {
                $cards[] = $rendered;
            } else {
                $boxes[] = $rendered;
            }
        }

        return $this->render('dashboard/dashboard.html.twig', [
            'cards' => $cards,
            'boxes' => $boxes,
            'shown' => $shown,
            'offered' => $this->layout->offered($key),
            'editing' => $request->query->getBoolean('edit'),
        ]);
    }

    #[Route('/dashboard/widgets/add', name: 'core_dashboard_widget_add', methods: ['POST'], options: ['login_only' => true])]
    public function add(Request $request): Response
    {
        $this->checkToken($request);

        return $this->change(fn(string $key) => $this->layout->add($key, (string) $request->request->get('widget')));
    }

    #[Route('/dashboard/widgets/{key}/remove', name: 'core_dashboard_widget_remove', methods: ['POST'], options: ['login_only' => true])]
    public function remove(Request $request, string $key): Response
    {
        $this->checkToken($request);

        return $this->change(fn(string $principal) => $this->layout->remove($principal, $key));
    }

    #[Route('/dashboard/widgets/{key}/up', name: 'core_dashboard_widget_up', methods: ['POST'], options: ['login_only' => true])]
    public function up(Request $request, string $key): Response
    {
        $this->checkToken($request);

        return $this->change(fn(string $principal) => $this->layout->move($principal, $key, -1));
    }

    #[Route('/dashboard/widgets/{key}/down', name: 'core_dashboard_widget_down', methods: ['POST'], options: ['login_only' => true])]
    public function down(Request $request, string $key): Response
    {
        $this->checkToken($request);

        return $this->change(fn(string $principal) => $this->layout->move($principal, $key, 1));
    }

    /** @param callable(string): void $change */
    private function change(callable $change): Response
    {
        try {
            $change($this->principalKey());
        } catch (UnknownWidgetException) {
            throw $this->createNotFoundException();
        }

        return $this->redirectToRoute('core_dashboard', ['edit' => 1], Response::HTTP_SEE_OTHER);
    }

    private function checkToken(Request $request): void
    {
        if (!$this->isCsrfTokenValid('dashboard', (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }
    }

    private function principalKey(): string
    {
        $user = $this->getUser();
        if (!$user instanceof PrincipalInterface) {
            throw $this->createAccessDeniedException();
        }

        return $user->key();
    }
}
