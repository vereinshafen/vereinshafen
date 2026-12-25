<?php

// Reports unescaped output in the templates (SEC-16): `VEREINSHAFEN_DATA_DIR=<empty folder> php tests/Linter/check-templates.php`.

use Psr\Container\ContainerInterface;
use Symfony\Component\Dotenv\Dotenv;
use Twig\Environment;
use Vereinshafen\Core\Kernel;
use Vereinshafen\Core\Tests\Linter\TemplateOutput;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

(new Dotenv())->bootEnv(dirname(__DIR__, 2) . '/.env');

// The test kernel, where the container hands out private services.
$kernel = new Kernel('test', false);
$kernel->boot();
$container = $kernel->getContainer()->get('test.service_container');
assert($container instanceof ContainerInterface);
$twig = $container->get('twig');
assert($twig instanceof Environment);

$check = new TemplateOutput($twig);
$findings = $check->findings($check->sources());
foreach ($findings as $finding) {
    fwrite(STDERR, $finding . "\n");
}
exit($findings === [] ? 0 : 1);
