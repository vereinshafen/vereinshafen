<?php

namespace Vereinshafen\Core\Tests\Dashboard;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Vereinshafen\Core\Access\Actor;
use Vereinshafen\Core\Dashboard\DashboardLayout;
use Vereinshafen\Core\Dashboard\DashboardWidgetInterface;
use Vereinshafen\Core\Dashboard\DashboardWidgetSize;
use Vereinshafen\Core\Dashboard\RenderedWidget;
use Vereinshafen\Core\Tests\Support\ActsAs;

final class DashboardLayoutTest extends KernelTestCase
{
    private const string MEMBER = 'member:1';
    private const string OTHER = 'member:2';

    #[Test]
    public function UI_09_DefaultSets(): void
    {
        $layout = self::layout(self::widgets());

        $shown = $layout->shown(self::MEMBER);
        self::assertSame(['a.top', 'a.card', 'b.card'], self::keys($shown, DashboardWidgetSize::Card));
        self::assertSame(['b.box', 'a.box'], self::keys($shown, DashboardWidgetSize::Box));
        foreach ($shown as $rendered) {
            self::assertSame($rendered->widget->render(), $rendered->html, sprintf('"%s" is not shown with its HTML.', $rendered->widget->key()));
        }

        self::assertSame(['Andere Box', 'Zusatzkarte'], array_map(static fn(DashboardWidgetInterface $widget): string => $widget->label(), $layout->offered(self::MEMBER)));
    }

    #[Test]
    public function UI_09_ArrangementPerPrincipal(): void
    {
        ActsAs::account(self::getContainer(), self::MEMBER);
        $layout = self::layout(self::widgets());

        $layout->remove(self::MEMBER, 'a.card');
        $layout->add(self::MEMBER, 'x.extra');
        self::assertSame(['a.top', 'b.card', 'x.extra'], self::keys($layout->shown(self::MEMBER), DashboardWidgetSize::Card), 'The added widget does not stand last of its size.');
        $layout->move(self::MEMBER, 'x.extra', -1);
        $layout->move(self::MEMBER, 'a.box', -1);
        // At the edges, also where a widget of the other size follows, nothing happens.
        $layout->move(self::MEMBER, 'a.top', -1);
        $layout->move(self::MEMBER, 'b.card', 1);
        $layout->move(self::MEMBER, 'b.box', 1);

        $expected = [['a.top', 'x.extra', 'b.card'], ['a.box', 'b.box']];
        self::assertSame($expected, self::bothRows($layout->shown(self::MEMBER)));

        self::entityManager()->clear();
        $again = self::layout(self::widgets());
        self::assertSame($expected, self::bothRows($again->shown(self::MEMBER)), 'The arrangement is not remembered.');
        self::assertSame(['Andere Box', 'Karte A'], array_map(static fn(DashboardWidgetInterface $widget): string => $widget->label(), $again->offered(self::MEMBER)));
        self::assertSame([['a.top', 'a.card', 'b.card'], ['b.box', 'a.box']], self::bothRows($again->shown(self::OTHER)), 'Another principal does not get the default sets.');
    }

    #[Test]
    public function UI_09_LaterDefaultsAtTheEnd(): void
    {
        ActsAs::account(self::getContainer(), self::MEMBER);
        self::layout(self::widgets())->remove(self::MEMBER, 'a.card');

        self::entityManager()->clear();
        $later = self::layout([
            ...self::widgets(),
            self::widget('c.card', 'Karte C', DashboardWidgetSize::Card, true, 1000),
            self::widget('c.box', 'Box C', DashboardWidgetSize::Box, true, 1000),
        ]);

        self::assertSame([['a.top', 'b.card', 'c.card'], ['b.box', 'a.box', 'c.box']], self::bothRows($later->shown(self::MEMBER)));
        self::assertContains('a.card', array_map(static fn(DashboardWidgetInterface $widget): string => $widget->key(), $later->offered(self::MEMBER)), 'The removed default widget is not offered.');
    }

    /** @return iterable<string, array{'add'|'remove'|'move'|'forget', 'the own account'|'another account'|'the administrator'|'the system', bool}> method, who acts, served */
    public static function ownAccountCases(): iterable
    {
        foreach (['add', 'remove', 'move'] as $method) {
            yield sprintf('%s for the own key', $method) => [$method, 'the own account', true];
            yield sprintf('%s for another account\'s key', $method) => [$method, 'another account', false];
            yield sprintf('%s by the system', $method) => [$method, 'the system', false];
        }
        yield 'forget by the administrator' => ['forget', 'the administrator', false];
        yield 'forget by the system' => ['forget', 'the system', true];
    }

    /**
     * @param 'add'|'remove'|'move'|'forget'                                       $method
     * @param 'the own account'|'another account'|'the administrator'|'the system' $actor
     */
    #[Test]
    #[DataProvider('ownAccountCases')]
    public function SEC_23_OwnAccount(string $method, string $actor, bool $expected): void
    {
        $container = self::getContainer();
        $layout = self::layout(self::widgets());
        $defaults = ['a.top', 'a.card', 'b.card'];
        if ($method === 'forget') {
            ActsAs::account($container, self::MEMBER);
            $layout->remove(self::MEMBER, 'a.card');
        }
        [$call, $before, $after] = match ($method) {
            'add' => [static fn() => $layout->add(self::MEMBER, 'x.extra'), $defaults, [...$defaults, 'x.extra']],
            'remove' => [static fn() => $layout->remove(self::MEMBER, 'a.card'), $defaults, ['a.top', 'b.card']],
            'move' => [static fn() => $layout->move(self::MEMBER, 'a.card', -1), $defaults, ['a.card', 'a.top', 'b.card']],
            'forget' => [static fn() => $layout->forget(self::MEMBER), ['a.top', 'b.card'], $defaults],
        };

        match ($actor) {
            'the own account' => ActsAs::account($container, self::MEMBER),
            'another account' => ActsAs::account($container, self::OTHER),
            'the administrator' => ActsAs::administrator($container),
            'the system' => ActsAs::system($container),
        };
        $served = true;
        try {
            $call();
        } catch (AccessDeniedException) {
            $served = false;
        }

        self::assertSame($expected, $served, sprintf('%s of the dashboard of %s by %s was %s.', $method, self::MEMBER, $actor, $served ? 'served' : 'refused'));
        ActsAs::account($container, self::MEMBER);
        self::assertSame($expected ? $after : $before, self::keys($layout->shown(self::MEMBER), DashboardWidgetSize::Card), sprintf('%s by %s left the wrong cards.', $method, $actor));
    }

    /**
     * Default cards a.top (300), a.card and b.card (100 each), default boxes b.box (200) and a.box (50),
     * x.extra and y.extra outside the default sets, z.hidden and w.hidden without the right.
     *
     * @return list<DashboardWidgetInterface>
     */
    private static function widgets(): array
    {
        return [
            self::widget('b.card', 'Karte B', DashboardWidgetSize::Card, true, 100),
            self::widget('a.card', 'Karte A', DashboardWidgetSize::Card, true, 100),
            self::widget('a.box', 'Box A', DashboardWidgetSize::Box, true, 50),
            self::widget('x.extra', 'Zusatzkarte', DashboardWidgetSize::Card, false, 0),
            self::widget('a.top', 'Oberste Karte', DashboardWidgetSize::Card, true, 300),
            self::widget('y.extra', 'Andere Box', DashboardWidgetSize::Box, false, 0),
            self::widget('b.box', 'Box B', DashboardWidgetSize::Box, true, 200),
            self::widget('z.hidden', 'Ohne Recht', DashboardWidgetSize::Card, true, 500, ''),
            self::widget('w.hidden', 'Auch ohne Recht', DashboardWidgetSize::Box, false, 0, ''),
        ];
    }

    private static function widget(string $key, string $label, DashboardWidgetSize $size, bool $inDefaultSet, int $order, ?string $html = null): DashboardWidgetInterface
    {
        $html ??= sprintf('<div id="%s"></div>', $key);

        return new class($key, $label, $size, $inDefaultSet, $order, $html) implements DashboardWidgetInterface {
            public function __construct(
                private readonly string $key,
                private readonly string $label,
                private readonly DashboardWidgetSize $size,
                private readonly bool $inDefaultSet,
                private readonly int $order,
                private readonly string $html,
            ) {
            }

            public function key(): string
            {
                return $this->key;
            }

            public function label(): string
            {
                return $this->label;
            }

            public function size(): DashboardWidgetSize
            {
                return $this->size;
            }

            public function inDefaultSet(): bool
            {
                return $this->inDefaultSet;
            }

            public function defaultOrder(): int
            {
                return $this->order;
            }

            public function render(): string
            {
                return $this->html;
            }
        };
    }

    /** @param list<DashboardWidgetInterface> $widgets */
    private static function layout(array $widgets): DashboardLayout
    {
        $actor = self::getContainer()->get(Actor::class);
        self::assertInstanceOf(Actor::class, $actor);

        return new DashboardLayout(self::entityManager(), $actor, $widgets);
    }

    private static function entityManager(): EntityManagerInterface
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);

        return $entityManager;
    }

    /**
     * @param list<RenderedWidget> $shown
     *
     * @return list<string>
     */
    private static function keys(array $shown, DashboardWidgetSize $size): array
    {
        $keys = [];
        foreach ($shown as $rendered) {
            if ($rendered->widget->size() === $size) {
                $keys[] = $rendered->widget->key();
            }
        }

        return $keys;
    }

    /**
     * @param list<RenderedWidget> $shown
     *
     * @return array{list<string>, list<string>} the keys of the cards and of the boxes, in order
     */
    private static function bothRows(array $shown): array
    {
        return [self::keys($shown, DashboardWidgetSize::Card), self::keys($shown, DashboardWidgetSize::Box)];
    }
}
