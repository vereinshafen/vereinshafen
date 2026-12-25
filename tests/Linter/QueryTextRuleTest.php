<?php

namespace Vereinshafen\Core\Tests\Linter;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Vereinshafen\Core\Tests\Support\PhpStanRun;

/**
 * Queries with a variable glued in, planted in files the linter of the build reads as product code,
 * are reported with vereinshafen.queryText at their file and line.
 */
final class QueryTextRuleTest extends TestCase
{
    private const string IDENTIFIER = 'vereinshafen.queryText';

    private const string RAW_QUERY = <<<'PHP'
        <?php

        namespace Vereinshafen\Core\Planted;

        use Doctrine\DBAL\Connection;

        final class RawQuery
        {
            public function __construct(private readonly Connection $connection)
            {
            }

            public function run(string $name): void
            {
                $this->connection->executeStatement('DELETE FROM member WHERE name = ' . $name); // planted
                $this->connection->fetchAllAssociative('SELECT id FROM member WHERE name = ' . $name); // planted
                $this->connection->fetchOne('SELECT id FROM member WHERE name = ' . $name); // planted
                $this->connection->iterateAssociative('SELECT id FROM member WHERE name = ' . $name); // planted
                $this->connection->fetchOne('SELECT id FROM member WHERE name = ?', [$name]);
            }
        }
        PHP;

    private const string ORM_QUERY_BUILDER = <<<'PHP'
        <?php

        namespace Vereinshafen\Core\Planted;

        use Doctrine\ORM\EntityManagerInterface;

        final class OrmQueryBuilder
        {
            public function __construct(private readonly EntityManagerInterface $entityManager)
            {
            }

            public function run(string $name): void
            {
                $builder = $this->entityManager->createQueryBuilder();
                $builder->select('m.' . $name); // planted
                $builder->from('Vereinshafen\Members\Member\Member', 'm');
                $builder->where('m.name = ' . $name); // planted
                $builder->andWhere('m.city = ' . $name); // planted
                $builder->orWhere('m.street = ' . $name); // planted
                $builder->andWhere('m.email = :email');
                $builder->setParameter('email', $name);
            }
        }
        PHP;

    private const string DBAL_QUERY_BUILDER = <<<'PHP'
        <?php

        namespace Vereinshafen\Core\Planted;

        use Doctrine\DBAL\Connection;

        final class DbalQueryBuilder
        {
            public function __construct(private readonly Connection $connection)
            {
            }

            public function run(string $name): void
            {
                $builder = $this->connection->createQueryBuilder();
                $builder->select('id, ' . $name); // planted
                $builder->from('member');
                $builder->where('name = ' . $name); // planted
                $builder->andWhere('city = ' . $name); // planted
                $builder->andWhere('email = :email');
                $builder->setParameter('email', $name);
            }
        }
        PHP;

    private const string SORTING = <<<'PHP'
        <?php

        namespace Vereinshafen\Core\Planted;

        use Doctrine\DBAL\Connection;
        use Doctrine\ORM\EntityManagerInterface;

        final class Sorting
        {
            public function __construct(
                private readonly EntityManagerInterface $entityManager,
                private readonly Connection $connection,
            ) {
            }

            public function run(string $column, string $direction): void
            {
                $builder = $this->entityManager->createQueryBuilder();
                $builder->orderBy($column); // planted
                $builder->orderBy('m.name', $direction); // planted
                $builder->addOrderBy('m.city', 'ASC');

                $plain = $this->connection->createQueryBuilder();
                $plain->orderBy($column); // planted
                $plain->addOrderBy('city', 'DESC');
            }
        }
        PHP;

    private const string QUERY_LANGUAGE = <<<'PHP'
        <?php

        namespace Vereinshafen\Core\Planted;

        use Doctrine\ORM\EntityManagerInterface;

        final class QueryLanguage
        {
            public function __construct(private readonly EntityManagerInterface $entityManager)
            {
            }

            public function run(string $name): void
            {
                $this->entityManager->createQuery('SELECT m FROM Vereinshafen\Members\Member\Member m WHERE m.name = ' . $name); // planted
                $query = $this->entityManager->createQuery();
                $query->setDQL('SELECT m FROM Vereinshafen\Members\Member\Member m WHERE m.city = ' . $name); // planted
                $query->setDQL('SELECT m FROM Vereinshafen\Members\Member\Member m WHERE m.city = :city');
            }
        }
        PHP;

    private const string EXCEPTION_WITHOUT_REASON = <<<'PHP'
        <?php

        namespace Vereinshafen\Core\Planted;

        use Doctrine\DBAL\Connection;

        final class ExceptionWithoutReason
        {
            public function __construct(private readonly Connection $connection)
            {
            }

            public function run(string $table): void
            {
                // @phpstan-ignore vereinshafen.queryText
                $this->connection->executeStatement('DELETE FROM ' . $table); // planted
            }
        }
        PHP;

    private const string EXCEPTION_WITH_REASON = <<<'PHP'
        <?php

        namespace Vereinshafen\Core\Planted;

        use Doctrine\DBAL\Connection;

        final class ExceptionWithReason
        {
            public function __construct(private readonly Connection $connection)
            {
            }

            // @phpstan-ignore vereinshafen.unaskedWrite (planted: this test is about the query text, not about who acts)
            public function run(string $table): void
            {
                // @phpstan-ignore vereinshafen.queryText (the name of a table taken from the schema)
                $this->connection->executeStatement('DELETE FROM ' . $table);
            }
        }
        PHP;

    private const array FILES = [
        'src/RawQuery.php' => self::RAW_QUERY,
        'src/OrmQueryBuilder.php' => self::ORM_QUERY_BUILDER,
        'src/DbalQueryBuilder.php' => self::DBAL_QUERY_BUILDER,
        'src/Sorting.php' => self::SORTING,
        'src/QueryLanguage.php' => self::QUERY_LANGUAGE,
        'src/ExceptionWithoutReason.php' => self::EXCEPTION_WITHOUT_REASON,
        'src/ExceptionWithReason.php' => self::EXCEPTION_WITH_REASON,
    ];

    private static ?PhpStanRun $run = null;

    private static function linter(): PhpStanRun
    {
        return self::$run ??= PhpStanRun::over(self::FILES);
    }

    public static function tearDownAfterClass(): void
    {
        self::$run = null;
    }

    private static function assertPlantedReported(string $file): void
    {
        $expected = PhpStanRun::linesMarked(self::FILES[$file]);
        self::assertNotEmpty($expected);
        self::assertSame(
            $expected,
            self::linter()->linesWith(self::IDENTIFIER, $file),
            sprintf('The linter reports %s exactly at the planted lines; its errors: %s', $file, json_encode(self::linter()->errorsIn($file)))
        );
    }

    #[Test]
    public function SEC_15_RawQuery(): void
    {
        self::assertPlantedReported('src/RawQuery.php');
    }

    #[Test]
    public function SEC_15_OrmQueryBuilder(): void
    {
        self::assertPlantedReported('src/OrmQueryBuilder.php');
    }

    #[Test]
    public function SEC_15_DbalQueryBuilder(): void
    {
        self::assertPlantedReported('src/DbalQueryBuilder.php');
    }

    #[Test]
    public function SEC_15_Sorting(): void
    {
        self::assertPlantedReported('src/Sorting.php');
    }

    #[Test]
    public function SEC_15_QueryLanguage(): void
    {
        self::assertPlantedReported('src/QueryLanguage.php');
    }

    #[Test]
    public function SEC_15_ExceptionNeedsReason(): void
    {
        self::assertPlantedReported('src/ExceptionWithoutReason.php');
        self::assertSame(
            [],
            self::linter()->errorsIn('src/ExceptionWithReason.php'),
            'An exception with a reason lets its place pass without any error.'
        );
    }
}
