<?php

namespace Vereinshafen\Mail;

use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Environment;
use Vereinshafen\Layout\Api\PageSlotInterface;
use Vereinshafen\Mail\Form\TestMailType;

/** The test mail in the card of the mail settings. */
final readonly class TestMailSlot implements PageSlotInterface
{
    public function __construct(
        private Environment $twig,
        private FormFactoryInterface $formFactory,
        private UrlGeneratorInterface $urlGenerator,
        private RequestStack $requestStack
    ) {
    }

    public function slot(): string
    {
        return 'settings.mail';
    }

    public function html(): string
    {
        $options = ['action' => $this->urlGenerator->generate('mail_test')];
        $form = $this->formFactory->create(TestMailType::class, null, $options);
        $form->handleRequest($this->requestStack->getCurrentRequest());

        return $this->twig->render('mail/test_mail.html.twig', ['form' => $form->createView()]);
    }
}
