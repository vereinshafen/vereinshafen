<?php

namespace Vereinshafen\Finance\Import;

use Doctrine\ORM\EntityManagerInterface;
use InvalidArgumentException;
use LogicException;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Vereinshafen\Core\File\FileStorage;
use Vereinshafen\Core\Security\PrincipalInterface;
use Vereinshafen\Finance\Account\Account;
use Vereinshafen\Finance\Account\AccountKind;
use Vereinshafen\Finance\Account\AccountService;
use Vereinshafen\Finance\Account\BalanceService;
use Vereinshafen\Finance\FinanceAccess;
use Vereinshafen\Finance\Intake\BookingIntake;

/** The flow of a file import: upload, preview, commit or discard. */
#[Autoconfigure(public: true)]
final readonly class ImportService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private StatementReader $reader,
        private PendingUploads $pending,
        private BookingIntake $intake,
        private BalanceService $balances,
        private FileStorage $files,
        private FinanceAccess $access,
        private Security $security,
    ) {
    }

    /**
     * @return string the token
     *
     * @throws ImportRefusedException
     * @throws \Vereinshafen\Finance\Booking\BookingRefusedException
     */
    public function upload(int $accountId, string $path, string $fileName): string
    {
        $account = $this->importable($accountId);
        $this->access->assertMayBook([(int) $account->getArea()->getId()]);
        $this->reader->read($path, $fileName, $account);

        return $this->pending->keep($accountId, $fileName, $this->principalKey(), $path);
    }

    /**
     * @throws InvalidArgumentException unknown token
     * @throws ImportRefusedException
     */
    public function preview(string $token): ImportPreview
    {
        $upload = $this->pending->find($token, $this->principalKey());
        $account = $this->importable($upload['accountId']);
        try {
            $this->access->assertMayBook([(int) $account->getArea()->getId()]);
        } catch (AccessDeniedException) {
            throw new InvalidArgumentException('Unknown upload.');
        }
        $reading = $this->reader->read($upload['path'], $upload['fileName'], $account);
        $preview = $this->intake->preview($upload['accountId'], $reading->bookings);
        $computed = null;
        if ($reading->closing !== null) {
            $on = $reading->closing->on;
            $computed = $this->balances->balance($upload['accountId'], $on);
            foreach ($preview->new as $booking) {
                if ($booking->bookedOn <= $on) {
                    $computed += $booking->amountCents;
                }
            }
        }

        return new ImportPreview($token, $upload['accountId'], $upload['fileName'], $reading->formatLabel, $reading->formatDomain, $preview, $reading->unreadable, $reading->closing, $computed);
    }

    /**
     * @return int the id of the intake
     *
     * @throws InvalidArgumentException                              unknown token
     * @throws ImportRefusedException
     * @throws \Vereinshafen\Finance\Booking\BookingRefusedException
     */
    public function commit(string $token): int
    {
        $upload = $this->pending->find($token, $this->principalKey());
        $account = $this->importable($upload['accountId']);
        $reading = $this->reader->read($upload['path'], $upload['fileName'], $account);
        $preview = $this->intake->preview($upload['accountId'], $reading->bookings);
        $this->access->assertMayBook([(int) $account->getArea()->getId()]);
        $stored = $this->files->store('finance', $upload['path']);
        $intakeId = $this->intake->commit($upload['accountId'], $reading->source, $upload['fileName'], $preview, $reading->closing, $stored->getId());
        $identifier = AccountService::normalise($reading->accountIdentifier);
        if ($identifier !== null && $account->getIdentifier() === null) {
            $account->setIdentifier($identifier);
            $this->entityManager->flush();
        }
        $this->pending->remove($token);

        return $intakeId;
    }

    public function discard(string $token): void
    {
        $this->pending->find($token, $this->principalKey());
        $this->pending->remove($token);
    }

    private function importable(int $accountId): Account
    {
        $account = $this->entityManager->find(Account::class, $accountId);
        if (!$account instanceof Account || !in_array($account->getKind(), [AccountKind::Bank, AccountKind::Paypal], true)) {
            throw new ImportRefusedException(ImportRefusal::NotImportable);
        }

        return $account;
    }

    private function principalKey(): string
    {
        $user = $this->security->getUser();
        if (!$user instanceof PrincipalInterface) {
            throw new LogicException('Nobody is logged in.');
        }

        return $user->key();
    }
}
