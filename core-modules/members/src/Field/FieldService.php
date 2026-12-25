<?php

namespace Vereinshafen\Members\Field;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Vereinshafen\Core\Access\Actor;
use Vereinshafen\Core\Validation\InvalidNameException;
use Vereinshafen\Members\InUseException;
use Vereinshafen\Members\MembersModule;

#[Autoconfigure(public: true)]
final class FieldService
{
    public const int MAX_LISTED = 20;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly FieldRepository $fields,
        private readonly Actor $actor,
    ) {
    }

    /**
     * The key comes from the label ("T-Shirt-Größe" => "t_shirt_groesse"; "_2" when taken; "feld" when nothing is left).
     *
     * @param list<string> $options trimmed, without blanks; only for Choice, there at least one and no duplicate
     *
     * @throws InvalidNameException|InvalidFieldException
     */
    public function create(string $label, FieldType $type, array $options, int $position, bool $inList, bool $required = false, bool $memberEditable = false): Field
    {
        $this->actor->require(MembersModule::WRITE);
        $label = $this->validLabel($label);
        $options = $this->validOptions($type, $options);
        if ($inList) {
            $this->checkListed();
        }
        $field = new Field($this->newKey($label), $label, $type, $options, $position, $inList, $required && $type !== FieldType::Boolean, $memberEditable);
        $this->entityManager->persist($field);
        $this->entityManager->flush();

        return $field;
    }

    /**
     * The type and the key stay.
     *
     * @param list<string> $options
     *
     * @throws InvalidNameException|InvalidFieldException|InUseException
     */
    public function update(Field $field, string $label, array $options, int $position, bool $inList, bool $required = false, bool $memberEditable = false): void
    {
        $this->actor->require(MembersModule::WRITE);
        $label = $this->validLabel($label, $field);
        $options = $this->validOptions($field->getType(), $options);
        if ($inList && !$field->isInList()) {
            $this->checkListed();
        }
        $removed = array_diff($field->getOptions(), $options);
        if ($removed !== []) {
            // MariaDB takes "Segel" and "segel" for the same text, also in GROUP BY, so the values are compared here.
            $values = $this->entityManager->createQuery('SELECT v.value FROM ' . FieldValue::class . ' v WHERE v.field = :field')
                ->setParameter('field', $field)
                ->getSingleColumnResult();
            $members = count(array_filter($values, static fn(string $value): bool => in_array($value, $removed, true)));
            if ($members > 0) {
                throw new InUseException($members);
            }
        }
        $field->update($label, $options, $position, $inList, $required && $field->getType() !== FieldType::Boolean, $memberEditable);
        $this->entityManager->flush();
    }

    /** With the values of all members. */
    public function delete(Field $field): void
    {
        $this->actor->require(MembersModule::WRITE);
        $this->entityManager->remove($field);
        $this->entityManager->flush();
    }

    private function validLabel(string $label, ?Field $except = null): string
    {
        $label = trim($label);
        if ($label === '') {
            throw new InvalidNameException(InvalidNameException::BLANK);
        }
        if (mb_strlen($label) > 100) {
            throw new InvalidNameException(InvalidNameException::TOO_LONG);
        }
        $query = $this->entityManager->createQueryBuilder()
            ->select('COUNT(f.id)')
            ->from(Field::class, 'f')
            ->where('LOWER(f.label) = :label')
            ->setParameter('label', mb_strtolower($label));
        if ($except?->getId() !== null) {
            $query->andWhere('f.id <> :id')->setParameter('id', $except->getId());
        }
        if ((int) $query->getQuery()->getSingleScalarResult() > 0) {
            throw new InvalidNameException(InvalidNameException::TAKEN);
        }

        return $label;
    }

    /**
     * @param list<string> $options
     *
     * @return list<string>
     */
    private function validOptions(FieldType $type, array $options): array
    {
        if ($type !== FieldType::Choice) {
            return [];
        }
        $options = array_values(array_filter(array_map(trim(...), $options), static fn(string $option): bool => $option !== ''));
        if ($options === []) {
            throw new InvalidFieldException(InvalidFieldException::NO_OPTIONS);
        }
        if (count(array_unique($options)) !== count($options)) {
            throw new InvalidFieldException(InvalidFieldException::DUPLICATE_OPTION);
        }

        return $options;
    }

    private function checkListed(): void
    {
        $listed = count($this->fields->listed());
        if ($listed >= self::MAX_LISTED) {
            throw new InvalidFieldException(InvalidFieldException::TOO_MANY_LISTED);
        }
    }

    private function newKey(string $label): string
    {
        $key = strtr(mb_strtolower($label), ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss']);
        $key = trim((string) preg_replace('/[^a-z0-9]+/', '_', $key), '_');
        $key = $key === '' ? 'feld' : (ctype_digit($key[0]) ? 'feld_' . $key : $key);
        $key = substr($key, 0, 55);
        $taken = array_map(static fn(Field $field): string => $field->getKey(), $this->fields->ordered());
        $candidate = $key;
        for ($number = 2; in_array($candidate, $taken, true); ++$number) {
            $candidate = $key . '_' . $number;
        }

        return $candidate;
    }
}
