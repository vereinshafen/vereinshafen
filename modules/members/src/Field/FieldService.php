<?php

namespace Vereinshafen\Members\Field;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Vereinshafen\Core\Validation\InvalidNameException;
use Vereinshafen\Members\InUseException;

#[Autoconfigure(public: true)]
final class FieldService
{
    public const int MAX_LISTED = 20;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly FieldRepository $fields,
    ) {
    }

    /**
     * The key comes from the label ("T-Shirt-Größe" => "t_shirt_groesse"; "_2" when taken; "feld" when nothing is left).
     *
     * @param list<string> $options trimmed, without blanks; only for Choice, there at least one and no duplicate
     *
     * @throws InvalidNameException|InvalidFieldException
     */
    public function create(string $label, FieldType $type, array $options, int $position, bool $inList): Field
    {
        $label = $this->validLabel($label);
        $options = $this->validOptions($type, $options);
        if ($inList) {
            $this->checkListed();
        }
        $field = new Field($this->newKey($label), $label, $type, $options, $position, $inList);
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
    public function update(Field $field, string $label, array $options, int $position, bool $inList): void
    {
        $label = $this->validLabel($label, $field);
        $options = $this->validOptions($field->getType(), $options);
        if ($inList && !$field->isInList()) {
            $this->checkListed();
        }
        $removed = array_diff($field->getOptions(), $options);
        if ($removed !== []) {
            // The database may compare texts loosely ("Segel" = "segel"), so the stored values are compared here.
            $rows = $this->entityManager->createQuery('SELECT v.value AS value, COUNT(v.value) AS members FROM ' . FieldValue::class . ' v WHERE v.field = :field GROUP BY v.value')
                ->setParameter('field', $field)
                ->getArrayResult();
            $members = 0;
            foreach ($rows as $row) {
                if (in_array($row['value'], $removed, true)) {
                    $members += (int) $row['members'];
                }
            }
            if ($members > 0) {
                throw new InUseException($members);
            }
        }
        $field->update($label, $options, $position, $inList);
        $this->entityManager->flush();
    }

    /** With the values of all members. */
    public function delete(Field $field): void
    {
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
