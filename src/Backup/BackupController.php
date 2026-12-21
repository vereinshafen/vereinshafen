<?php

namespace Vereinshafen\Core\Backup;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\DoctrineDbalStore;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;
use Vereinshafen\Core\Kernel;
use Vereinshafen\Core\Step\StepRun;
use Vereinshafen\Core\Step\StepStatus;

/**
 * The backup in the browser: a run "backup" of the BackupWriter, started by a
 * button and advanced by the page, one step per call, until it is done.
 */
#[IsGranted('core.backup')]
final class BackupController extends AbstractController
{
    public function __construct(
        private readonly BackupWriter $writer,
        private readonly BackupFolder $folder,
        private readonly Connection $connection,
        private readonly TranslatorInterface $translator,
        #[Autowire(service: 'kernel')]
        private readonly Kernel $kernel,
    ) {
    }

    #[Route('/system/backup', name: 'core_backup', methods: ['GET'])]
    public function index(): Response
    {
        $archives = [];
        foreach ($this->folder->archives() as $name) {
            $path = $this->folder->path() . '/' . $name;
            $archives[] = ['name' => $name, 'time' => (int) filemtime($path), 'size' => self::size((int) filesize($path))];
        }

        return $this->render('backup/index.html.twig', ['archives' => $archives, 'running' => $this->archive() !== null]);
    }

    #[Route('/system/backup/start', name: 'core_backup_start', methods: ['POST'])]
    public function start(Request $request): Response
    {
        $this->denyUnlessCsrf('backup-start', $request);
        if ($this->archive() === null) {
            @unlink($this->runDir() . '/backup.json');
            (new Filesystem())->dumpFile($this->marker(), $this->folder->newArchive());
        }

        return $this->redirectToRoute('core_backup', [], Response::HTTP_SEE_OTHER);
    }

    #[Route('/system/backup/advance', name: 'core_backup_advance', methods: ['POST'])]
    public function advance(Request $request): Response
    {
        $this->denyUnlessCsrf('backup-advance', $request);
        $archive = $this->archive();
        if ($archive !== null) {
            $progress = (new StepRun('backup', $this->runDir(), new LockFactory(new DoctrineDbalStore($this->connection, ['db_table' => 'core__lock']))))
                ->advance($this->writer->forArchive($archive));
            if ($progress->status === StepStatus::Done) {
                @unlink($this->marker());
                @unlink($this->runDir() . '/backup.json');
                $this->addFlash('success', $this->translator->trans('backup.done', [], 'core'));
            } elseif ($progress->status === StepStatus::Failed) {
                @unlink($this->marker());
                @unlink($archive . '.part');
                @unlink($this->runDir() . '/backup.json');
                $this->addFlash('danger', $this->translator->trans('backup.failed', ['%error%' => (string) $progress->error], 'core'));
            }
        }

        return $this->redirectToRoute('core_backup', [], Response::HTTP_SEE_OTHER);
    }

    #[Route('/system/backup/download/{name}', name: 'core_backup_download', methods: ['GET'])]
    public function download(string $name): Response
    {
        if (!in_array($name, $this->folder->archives(), true)) {
            throw $this->createNotFoundException();
        }
        // Not a BinaryFileResponse: it calls ignore_user_abort(), which shared hosts disable.
        $path = $this->folder->path() . '/' . $name;
        $response = new StreamedResponse(static function () use ($path): void {
            readfile($path);
        }, 200, [
            'Content-Type' => 'application/gzip',
            'Content-Length' => (string) filesize($path),
            'X-Content-Type-Options' => 'nosniff',
        ]);
        $response->headers->set('Content-Disposition', $response->headers->makeDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, $name));

        return $response;
    }

    private function runDir(): string
    {
        return $this->kernel->dataDir() . '/run';
    }

    private function marker(): string
    {
        return $this->runDir() . '/backup-archive.txt';
    }

    /** The path of the archive of the run in progress. */
    private function archive(): ?string
    {
        $path = @file_get_contents($this->marker());

        return $path === false || $path === '' ? null : $path;
    }

    private function denyUnlessCsrf(string $tokenId, Request $request): void
    {
        if (!$this->isCsrfTokenValid($tokenId, (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }
    }

    private static function size(int $bytes): string
    {
        $value = (float) $bytes;
        foreach (['B', 'KB', 'MB'] as $unit) {
            if ($value < 1024) {
                return ($unit === 'B' ? (string) $bytes : number_format($value, 1, ',', '.')) . ' ' . $unit;
            }
            $value /= 1024;
        }

        return number_format($value, 1, ',', '.') . ' GB';
    }
}
