<?php

namespace Vereinshafen\Core\Background;

use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Vereinshafen\Core\Environment\TimeLimit;
use Vereinshafen\Core\Module\ModuleTakeOverStart;

/** Background work by a web address, for hosts without a command line: the hoster's cron or an outside service calls it. */
final class CronController
{
    private const int SLICE = 25;

    public function __construct(private readonly CronToken $token, private readonly CronRunner $runner, private readonly ModuleTakeOverStart $takeOver)
    {
    }

    #[Route('/cron/{token}', name: 'core_cron', requirements: ['token' => '[^/]+'], methods: ['GET', 'HEAD', 'POST'], options: ['public' => true])]
    public function __invoke(string $token): Response
    {
        if (!$this->token->matches($token)) {
            return new Response('', Response::HTTP_NOT_FOUND, ['Content-Type' => 'text/plain']);
        }

        TimeLimit::set(self::SLICE + 30);
        TimeLimit::ignoreAbort();
        $this->takeOver->advanceQueued();
        $done = $this->runner->run(self::SLICE);

        return new Response($done ? 'ok' : 'busy', Response::HTTP_OK, ['Content-Type' => 'text/plain']);
    }
}
