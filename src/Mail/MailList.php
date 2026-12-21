<?php

namespace Vereinshafen\Core\Mail;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Vereinshafen\Core\Listing\Column;
use Vereinshafen\Core\Listing\ListDefinition;
use Vereinshafen\Core\Listing\ListProviderInterface;

/** Every mail of the outbox, newest first, for the administrator. */
final class MailList implements ListProviderInterface
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UrlGeneratorInterface $urls,
    ) {
    }

    public static function name(): string
    {
        return 'core.mails';
    }

    public function access(): string
    {
        return 'core.mail.manage';
    }

    public function definition(): ListDefinition
    {
        return new ListDefinition(
            domain: 'core',
            columns: [
                new Column('recipient', 'mail.recipient', 'm.recipient', searchable: true, sortable: true),
                new Column('subject', 'mail.subject', 'm.subject', searchable: true, sortable: true),
                new Column('state', 'mail.state', 'm.state', template: 'mail/_state.html.twig'),
                new Column('created', 'mail.created', 'm.createdAt', property: 'createdAt', sortable: true, template: 'components/Core/Date.html.twig'),
            ],
            defaultSort: '-created',
            rowLink: fn(object $row): string => $this->urls->generate('core_mail_show', ['id' => $row instanceof MailMessage ? $row->getId() : 0]),
            emptyKey: 'mail.empty'
        );
    }

    public function queryBuilder(): QueryBuilder
    {
        return $this->entityManager->createQueryBuilder()->select('m')->from(MailMessage::class, 'm');
    }
}
