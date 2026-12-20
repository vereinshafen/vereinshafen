<?php

namespace Vereinshafen\Finance\Booking;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\PropertyAccess\PropertyAccessorInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveArg;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\Attribute\PostHydrate;
use Symfony\UX\LiveComponent\Attribute\PreReRender;
use Symfony\UX\LiveComponent\ComponentToolsTrait;
use Symfony\UX\LiveComponent\DefaultActionTrait;
use Symfony\UX\LiveComponent\LiveCollectionTrait;
use Symfony\UX\TwigComponent\Attribute\PostMount;
use Vereinshafen\Core\Money\Euro;
use Vereinshafen\Core\Money\InvalidAmountException;
use Vereinshafen\Finance\FinanceAccess;
use Vereinshafen\Finance\FinanceModule;

/** The form that splits a booking into parts, with the live sum. */
#[IsGranted(FinanceModule::BOOK)]
#[AsLiveComponent('Finance:Split', template: '@Finance/booking/split.html.twig')]
final class Split
{
    use ComponentToolsTrait;
    use DefaultActionTrait;
    use LiveCollectionTrait;

    private const string PARTS = 'booking[parts]';

    #[LiveProp]
    public int $bookingId = 0;

    private ?Booking $booking = null;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly FormFactoryInterface $forms,
        private readonly FinanceAccess $access,
    ) {
    }

    /** The right to book is checked for this booking on every request, not only when the page is built. */
    #[PostMount(priority: 100)]
    #[PostHydrate]
    public function assertMayBook(): void
    {
        $booking = $this->booking();
        if ($booking->getKind() === BookingKind::AreaTransfer || !$this->access->mayBook($booking)) {
            throw new AccessDeniedException();
        }
    }

    /** A part removed while a late value for it is on its way stays away. */
    #[PreReRender(priority: 10)]
    public function dropRemoved(): void
    {
        foreach ($this->liveCollectionRemovedKeys[self::PARTS] ?? [] as $index) {
            unset($this->formValues['parts'][$index]);
        }
        // Half-typed amounts ("12,", "-") show no error before the field is saved or left unreadable.
        $this->validatedFields = array_values(array_filter($this->validatedFields, function (string $field): bool {
            if (preg_match('/^booking\.parts\.(\d+)\.amount$/', $field, $match) !== 1) {
                return true;
            }
            $text = trim((string) ($this->formValues['parts'][$match[1]]['amount'] ?? ''));

            return !($text !== '' && preg_match('/^-?[\d.]*,?$/', $text) === 1 && self::cents($text) === null);
        }));
    }

    /** Adds a part in the area of the account with the amount not yet distributed. */
    #[LiveAction]
    public function addPart(PropertyAccessorInterface $propertyAccessor): void
    {
        $rest = $this->getTotals()['rest'];
        $this->addCollectionItem($propertyAccessor, self::PARTS);
        $index = array_key_last($this->formValues['parts']);
        $booking = $this->booking();
        $area = $booking->getAccount()?->getArea() ?? $booking->getParts()[0]->getArea();
        $this->formValues['parts'][$index] = ['area' => (string) $area->getId(), 'category' => '', 'amount' => (new Euro($rest))->format()];
        $this->dispatchBrowserEvent('finance:focus', ['id' => sprintf('booking_parts_%d_amount', $index)]);
    }

    #[LiveAction]
    public function removePart(PropertyAccessorInterface $propertyAccessor, #[LiveArg] int $index): void
    {
        $this->removeCollectionItem($propertyAccessor, self::PARTS, $index);
        $this->dispatchBrowserEvent('finance:focus', ['id' => 'add-part']);
    }

    public function getBooking(): Booking
    {
        return $this->booking();
    }

    /**
     * What the typed parts add up to, in the direction of the booking; unreadable amounts count as 0.
     *
     * @return array{sum: int, rest: int, amount: int, unreadable: bool}
     */
    public function getTotals(): array
    {
        $sum = 0;
        $unreadable = false;
        foreach ($this->formValues['parts'] ?? [] as $part) {
            $text = trim((string) ($part['amount'] ?? ''));
            if ($text === '') {
                continue;
            }
            $cents = self::cents($text);
            $cents === null ? $unreadable = true : $sum += $cents;
        }
        $amount = abs($this->booking()->getAmountCents());

        return ['sum' => $sum, 'rest' => $amount - $sum, 'amount' => $amount, 'unreadable' => $unreadable];
    }

    /** @return FormInterface<mixed> */
    protected function instantiateForm(): FormInterface
    {
        $booking = $this->booking();

        return $this->forms->create(SplitType::class, SplitType::dataOf($booking), ['booking' => $booking]);
    }

    private function booking(): Booking
    {
        return $this->booking ??= $this->entityManager->find(Booking::class, $this->bookingId) ?? throw new AccessDeniedException();
    }

    private static function cents(string $text): ?int
    {
        try {
            return Euro::parse($text)->cents;
        } catch (InvalidAmountException) {
            return null;
        }
    }
}
