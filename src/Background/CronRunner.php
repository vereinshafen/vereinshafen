<?php

namespace Vereinshafen\Core\Background;

use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\FlockStore;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Event\WorkerMessageReceivedEvent;
use Symfony\Component\Messenger\Event\WorkerRunningEvent;
use Symfony\Component\Messenger\Handler\HandlersLocatorInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Worker;
use Vereinshafen\Core\Kernel;

/** One run of the cron command: the due tasks, then the queued messages until the queue is empty or the time is up. */
final class CronRunner
{
    public const string LOCK = 'vereinshafen-cron';
    private const int SECONDS = 50;

    private ?Worker $worker = null;
    private bool $stopped = false;

    public function __construct(
        private readonly ScheduledTasks $tasks,
        #[Autowire(service: 'kernel')]
        private readonly Kernel $kernel,
        #[Autowire(service: 'messenger.receiver_locator')]
        private readonly ContainerInterface $receivers,
        #[Autowire(service: 'messenger.default_bus')]
        private readonly MessageBusInterface $bus,
        #[Autowire(service: 'messenger.bus.default.messenger.handlers_locator')]
        private readonly HandlersLocatorInterface $handlers,
        #[Autowire(service: 'messenger.listener.reset_services')]
        private readonly EventSubscriberInterface $reset,
        private readonly EventDispatcherInterface $dispatcher,
        private readonly LoggerInterface $logger,
    ) {
    }

    /** @return bool false when another run holds the lock */
    public function run(): bool
    {
        $directory = $this->kernel->dataDir() . '/locks';
        (new Filesystem())->mkdir($directory);
        $lock = (new LockFactory(new FlockStore($directory)))->createLock(self::LOCK);
        if (!$lock->acquire()) {
            return false;
        }

        $end = microtime(true) + self::SECONDS;
        try {
            $this->tasks->runDue();
            if (!$this->stopped) {
                // At least a second, so a task that always takes the whole run cannot hold back the messages for good.
                $this->handleMessages(max(1.0, $end - microtime(true)));
            }
        } finally {
            $lock->release();
        }

        return true;
    }

    /** Ends the run after the message in hand. */
    public function stop(): void
    {
        $this->stopped = true;
        $this->worker?->stop();
    }

    private function handleMessages(float $seconds): void
    {
        $skip = function (WorkerMessageReceivedEvent $event): void {
            $envelope = $event->getEnvelope();
            if ($this->hasHandler($envelope)) {
                return;
            }
            $event->shouldHandle(false);
            $this->logger->warning('The message {class} waits in the queue: it has no handler.', ['class' => $envelope->getMessage()::class]);
        };
        $idle = static function (WorkerRunningEvent $event): void {
            if ($event->isWorkerIdle()) {
                $event->getWorker()->stop();
            }
        };
        $this->dispatcher->addListener(WorkerMessageReceivedEvent::class, $skip);
        $this->dispatcher->addListener(WorkerRunningEvent::class, $idle);
        $this->dispatcher->addSubscriber($this->reset);

        try {
            $this->worker = new Worker(['async' => $this->receivers->get('async')], $this->bus, $this->dispatcher, $this->logger);
            $this->worker->run(['time_limit' => $seconds]);
        } finally {
            $this->worker = null;
            $this->dispatcher->removeListener(WorkerMessageReceivedEvent::class, $skip);
            $this->dispatcher->removeListener(WorkerRunningEvent::class, $idle);
            $this->dispatcher->removeSubscriber($this->reset);
        }
    }

    private function hasHandler(Envelope $envelope): bool
    {
        foreach ($this->handlers->getHandlers($envelope) as $handler) {
            return true;
        }

        return false;
    }
}
