<?php

namespace Vereinshafen\Core\Setup;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\DoctrineDbalStore;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;
use Vereinshafen\Core\Access\SystemScope;
use Vereinshafen\Core\Backup\BackupReader;
use Vereinshafen\Core\Backup\RestoreRefusedException;
use Vereinshafen\Core\Backup\UnsafeArchiveException;
use Vereinshafen\Core\Kernel;
use Vereinshafen\Core\Module\ModuleRunReplay;
use Vereinshafen\Core\Security\AdminRepository;
use Vereinshafen\Core\Step\StepRun;
use Vereinshafen\Core\Step\StepStatus;

/**
 * The restore in the setup, as long as no administrator exists: an archive of <data dir>/restore is chosen or uploaded,
 * the run "setup-restore" (not the "restore" of the command, so a left run of the command is never continued here) of the BackupReader is started and advanced by the page, one step per call, until it is done.
 */
final class RestoreController extends AbstractController
{
    public function __construct(
        private readonly BackupReader $reader,
        private readonly ModuleRunReplay $replay,
        private readonly RestoreFolder $folder,
        private readonly AdminRepository $admins,
        private readonly Connection $connection,
        private readonly TranslatorInterface $translator,
        #[Autowire(service: 'kernel')]
        private readonly Kernel $kernel,
        #[Autowire(service: 'vereinshafen.system_scope')]
        private readonly SystemScope $scope,
    ) {
    }

    #[Route('/setup/restore/upload', name: 'core_setup_restore_upload', methods: ['POST'], options: ['public' => true])]
    public function upload(Request $request): Response
    {
        $this->guard('restore-upload', $request);
        $file = $request->files->get('archive');
        if (!$file instanceof UploadedFile || !$file->isValid()) {
            $this->addFlash('danger', $this->translator->trans('restore.upload_failed', [], 'core'));
        } else {
            $name = preg_replace('/[^A-Za-z0-9._-]/', '_', basename($file->getClientOriginalName())) ?? '';
            if (!str_ends_with($name, '.tar.gz') || str_starts_with($name, '.')) {
                $this->addFlash('danger', $this->translator->trans('restore.upload_name', [], 'core'));
            } else {
                $file->move($this->folder->path(), $name);

                // The uploaded archive is restored at once, like a chosen one.
                return $this->begin($name);
            }
        }

        return $this->redirectToRoute('core_setup', [], Response::HTTP_SEE_OTHER);
    }

    #[Route('/setup/restore/start', name: 'core_setup_restore_start', methods: ['POST'], options: ['public' => true])]
    public function start(Request $request): Response
    {
        $this->guard('restore-start', $request);
        $name = (string) $request->request->get('archive');
        if (!in_array($name, $this->folder->archives(), true)) {
            throw $this->createNotFoundException();
        }

        return $this->begin($name);
    }

    /** Checks the archive of the restore folder and marks it as the one to restore; the page then advances the run. */
    private function begin(string $name): Response
    {
        $path = $this->folder->path() . '/' . $name;
        try {
            $this->reader->forArchive($path)->steps();
        } catch (RestoreRefusedException|UnsafeArchiveException $e) {
            $this->addFlash('danger', $this->translator->trans('restore.failed', ['%error%' => $e->getMessage()], 'core'));

            return $this->redirectToRoute('core_setup', [], Response::HTTP_SEE_OTHER);
        }
        @unlink($this->runDir() . '/setup-restore.json');
        (new Filesystem())->dumpFile($this->folder->marker(), $path);

        return $this->redirectToRoute('core_setup_restore', [], Response::HTTP_SEE_OTHER);
    }

    #[Route('/setup/restore', name: 'core_setup_restore', methods: ['GET'], options: ['public' => true])]
    public function progress(): Response
    {
        if ($this->archive() === null) {
            $this->guard();

            return $this->redirectToRoute('core_setup', [], Response::HTTP_SEE_OTHER);
        }

        $token = $this->run()->data()['token'] ?? null;
        $due = is_string($token) && $this->replay->tokens()->due($token);

        return $this->render('setup/restore.html.twig', ['run_url' => $due ? '/system/modules/run/' . $token : '']);
    }

    #[Route('/setup/restore/advance', name: 'core_setup_restore_advance', methods: ['POST'], options: ['public' => true])]
    public function advance(Request $request): Response
    {
        $archive = $this->archive();
        $this->guard('restore-advance', $request, $archive !== null);
        if ($archive === null) {
            return $this->redirectToRoute('core_setup', [], Response::HTTP_SEE_OTHER);
        }
        $progress = $this->scope->run(fn() => $this->run()
            ->advance($this->reader->forArchive($archive, $request->request->get('ended') === '1')));
        if ($progress->status === StepStatus::Done) {
            $this->finish();
            $this->addFlash('success', $this->translator->trans('restore.done', [], 'core'));

            return $this->redirectToRoute('core_login', [], Response::HTTP_SEE_OTHER);
        }
        if ($progress->status === StepStatus::Failed) {
            $this->finish();
            $this->addFlash('danger', $this->translator->trans('restore.failed', ['%error%' => (string) $progress->error], 'core'));

            return $this->redirectToRoute('core_setup', [], Response::HTTP_SEE_OTHER);
        }

        return $this->redirectToRoute('core_setup_restore', [], Response::HTTP_SEE_OTHER);
    }

    /** Only an installation without administrator restores (a run in progress goes on), and only with the token of the form. */
    private function guard(?string $tokenId = null, ?Request $request = null, bool $running = false): void
    {
        // The run itself creates the administrator, before its last step.
        if (!$running && $this->admins->exists()) {
            throw $this->createNotFoundException();
        }
        if ($tokenId !== null && !$this->isCsrfTokenValid($tokenId, (string) $request?->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }
    }

    private function run(): StepRun
    {
        return new StepRun('setup-restore', $this->runDir(), new LockFactory(new DoctrineDbalStore($this->connection, ['db_table' => 'core__lock'])));
    }

    private function finish(): void
    {
        @unlink($this->folder->marker());
        @unlink($this->runDir() . '/setup-restore.json');
    }

    private function runDir(): string
    {
        return $this->kernel->dataDir() . '/run';
    }

    /** The path of the archive of the run in progress. */
    private function archive(): ?string
    {
        $path = @file_get_contents($this->folder->marker());

        return $path === false || $path === '' ? null : $path;
    }
}
