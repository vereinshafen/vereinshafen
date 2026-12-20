<?php

namespace Vereinshafen\Example;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;
use Vereinshafen\Core\Mail\InvalidMailAddressException;
use Vereinshafen\Core\Mail\MailAddress;
use Vereinshafen\Core\Mail\MailService;

/** The page /example/mail: sends the notes to an address the user enters, and only then. */
#[IsGranted(ExampleModule::USE)]
final class NoteMailController extends AbstractController
{
    #[Route('/mail', name: 'example_mail', methods: ['GET', 'POST'])]
    public function mail(Request $request, EntityManagerInterface $entityManager, MailService $mails, TranslatorInterface $translator): Response
    {
        $form = $this->createForm(NoteMailType::class);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            /** @var array{recipient: string} $data */
            $data = $form->getData();
            try {
                $to = new MailAddress($data['recipient']);
            } catch (InvalidMailAddressException) {
                $form->get('recipient')->addError(new FormError($translator->trans('mail.invalid', [], 'example')));
            }
            if (isset($to)) {
                $texts = $entityManager->createQueryBuilder()->select('n.text')->from(Note::class, 'n')->orderBy('n.createdAt', 'DESC')->addOrderBy('n.id', 'DESC')->getQuery()->getSingleColumnResult();
                $mails->sendTemplate('example.notes', $to, ['count' => (string) count($texts), 'notes' => implode("\n", array_map(static fn (string $text): string => '- ' . $text, $texts))]);
                $this->addFlash('success', $translator->trans('mail.sent', [], 'example'));

                return $this->redirectToRoute('example_mail', [], Response::HTTP_SEE_OTHER);
            }
        }

        return $this->render('@Example/mail.html.twig', ['form' => $form], new Response(null, $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }
}
