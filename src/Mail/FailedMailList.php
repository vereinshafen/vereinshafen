<?php

namespace Vereinshafen\Core\Mail;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Vereinshafen\Core\Listing\Column;
use Vereinshafen\Core\Listing\ListDefinition;
use Vereinshafen\Core\Listing\ListProviderInterface;

/** The failed and the stuck mails, newest first, for the administrator. */
final class FailedMailList implements ListProviderInterface
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UrlGeneratorInterface $urls,
    ) {
    }

    public static function name(): string
    {
        return 'core.failed_mails';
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
                new Column('subject', 'mail.subject', 'm.subject', searchable: true),
                new Column('error', 'mail.reason', 'm.error', template: 'mail/_error.html.twig'),
                new Column('created', 'mail.created', 'm.createdAt', property: 'createdAt', sortable: true, template: 'components/Core/Date.html.twig'),
                new Column('retry', 'mail.retry', 'm.id', property: 'id', template: 'mail/_retry.html.twig'),
            ],
            defaultSort: '-created',
            rowLink: fn(object $row): string => $this->urls->generate('core_mail_show', ['id' => $row instanceof MailMessage ? $row->getId() : 0]),
            emptyKey: 'mail.empty_failed'
        );
    }

    public function queryBuilder(): QueryBuilder
    {
        $cutOff = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->modify('-' . MailMessage::STUCK_SECONDS . ' seconds');

        return $this->entityManager->createQueryBuilder()
            ->select('m')
            ->from(MailMessage::class, 'm')
            ->where('m.state = :failed OR (m.state = :sending AND m.claimedAt < :cutOff)')
            ->setParameter('failed', MailState::Failed->value)
            ->setParameter('sending', MailState::Sending->value)
            ->setParameter('cutOff', $cutOff, 'datetime_immutable');
    }
}
