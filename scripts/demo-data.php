<?php

// Stores the demo data (all invented). Piped into the running app container by scripts/demo:
// docker compose exec -T app php < scripts/demo-data.php

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\PasswordHasher\Hasher\NativePasswordHasher;
use Vereinshafen\Access\Entity\Role;
use Vereinshafen\Access\Entity\RoleGrant;
use Vereinshafen\Area\Entity\Area;
use Vereinshafen\Kernel;
use Vereinshafen\User\Entity\User;

// The setup sends headers; without a buffer the session cannot start.
ob_start();
require '/app/vendor/autoload.php';

const PASSWORD = 'demo-passwort';

$kernel = new Kernel('prod', false);
$kernel->boot();

// The setup creates the club, the administrator, "Vorstand" with every right and the area "Verein".
$origin = 'http://localhost';
$page = $kernel->handle(Request::create($origin . '/setup'));
preg_match('/name="setup\[_token]"[^>]*value="([^"]*)"/', (string) $page->getContent(), $token);
$setup = $kernel->handle(Request::create($origin . '/setup', 'POST', [
    'setup' => [
        'club_name' => 'Musterverein',
        'email' => 'admin@example.org',
        'password' => ['first' => PASSWORD, 'second' => PASSWORD],
        '_token' => $token[1] ?? ''
    ]
], [], [], ['HTTP_ORIGIN' => $origin]));
if ($setup->getStatusCode() !== 302) {
    fwrite(STDERR, "The setup failed: status {$setup->getStatusCode()}\n");
    exit(1);
}

$entityManager = $kernel->getContainer()->get('doctrine')->getManager();
$hash = (new NativePasswordHasher())->hash(PASSWORD);

$board = $entityManager->getRepository(Role::class)->findOneBy([]);
if ($board === null) {
    fwrite(STDERR, "The setup made no role.\n");
    exit(1);
}
$youthRole = new Role('Jugendleitung');
$youthRole->setRights(['app.areas']);
$youth = new Area('Jugend');
$winter = new Area('Winterfest 2026');
$winter->setArchived(true);

$boardUser = new User('vorstand@example.org', false);
$youthUser = new User('jugend@example.org', false);
$member = new User('mitglied@example.org', false);
$locked = new User('gesperrt@example.org', false);
$locked->setLocked(true);

foreach ([$boardUser, $youthUser, $member, $locked] as $user) {
    $user->setPassword($hash);
    $entityManager->persist($user);
}
foreach ([$youthRole, $youth, new Area('Sommerfest'), $winter] as $entity) {
    $entityManager->persist($entity);
}
$entityManager->persist(new RoleGrant($boardUser, $board));
$entityManager->persist(new RoleGrant($youthUser, $youthRole, $youth));
$entityManager->persist(new RoleGrant($boardUser, $youthRole, $winter));
$entityManager->flush();

ob_end_clean();
