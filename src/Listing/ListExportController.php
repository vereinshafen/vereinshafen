<?php

namespace Vereinshafen\Core\Listing;

use DateTimeImmutable;
use DateTimeZone;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

final class ListExportController extends AbstractController
{
    public function __construct(
        private readonly ListRegistry $registry,
        private readonly ListExporter $exporter,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('/system/lists/{name}/export', name: 'core_list_export', requirements: ['name' => '[a-z][a-z0-9_.-]*'], methods: ['GET'])]
    public function export(string $name, Request $request): BinaryFileResponse
    {
        try {
            $list = $this->registry->get($name);
        } catch (ListNotFoundException) {
            throw $this->createNotFoundException();
        }
        $definition = $list->definition();
        if ($definition->exportKey === null) {
            throw $this->createNotFoundException();
        }
        $this->denyAccessUnlessGranted($list->access());

        $filters = $request->query->all('filters');
        $path = $this->exporter->export($list, $request->query->getString('q'), $request->query->getString('sort'), $filters);

        $file = sprintf('%s-%s.xlsx', $this->translator->trans($definition->exportKey, [], $definition->domain), (new DateTimeImmutable('now', new DateTimeZone('Europe/Berlin')))->format('Y-m-d'));
        $response = new BinaryFileResponse($path, 200, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
        $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, $file, 'export.xlsx');
        $response->deleteFileAfterSend(true);

        return $response;
    }
}
