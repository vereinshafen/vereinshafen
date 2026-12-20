<?php

namespace Vereinshafen\MassMail;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Vereinshafen\Core\Listing\Column;
use Vereinshafen\Core\Listing\ListDefinition;
use Vereinshafen\Core\Listing\ListProviderInterface;

/** All mass mails, newest first. */
final class MailingList implements ListProviderInterface
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UrlGeneratorInterface $urls,
    ) {
    }

    public static function name(): string
    {
        return 'mass_mail.mailings';
    }

    public function access(): string
    {
        return MassMailModule::SEND;
    }

    public function definition(): ListDefinition
    {
        return new ListDefinition(
            domain: 'mass_mail',
            columns: [
                new Column('subject', 'mailing.subject', 'm.subject', template: '@MassMail/_mailing_subject.html.twig', searchable: true, sortable: true),
                new Column('state', 'mailing.state', 'm.state', template: '@MassMail/_mailing_state.html.twig'),
                new Column('created', 'mailing.created', 'm.createdAt', property: 'createdAt', sortable: true, template: 'components/Core/Date.html.twig'),
            ],
            defaultSort: '-created',
            rowLink: fn(object $row): string => $this->urls->generate($row instanceof Mailing && $row->getState() === MailingState::Draft ? 'mass_mail_edit' : 'mass_mail_show', ['id' => $row instanceof Mailing ? $row->getId() : 0]),
            emptyKey: 'mailing.empty',
        );
    }

    public function queryBuilder(): QueryBuilder
    {
        return $this->entityManager->createQueryBuilder()->select('m')->from(Mailing::class, 'm');
    }
}
