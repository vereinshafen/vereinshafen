<?php

namespace Vereinshafen\Fixture\Careless;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Vereinshafen\Core\File\FileDownload;
use Vereinshafen\Core\File\FileUnavailableException;

/** Delivers the stored file whose number the request names, without asking whose it is. */
final class DownloadController extends AbstractController
{
    #[Route('/download', name: 'careless_download', methods: ['GET'])]
    #[IsGranted(CarelessModule::USE)]
    public function download(Request $request, FileDownload $download): Response
    {
        try {
            return $download->response((int) $request->query->get('file'), 'careless');
        } catch (FileUnavailableException) {
            throw $this->createNotFoundException();
        }
    }
}
