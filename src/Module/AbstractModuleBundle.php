<?php

namespace Vereinshafen\Core\Module;

use Doctrine\Bundle\DoctrineBundle\DependencyInjection\Compiler\DoctrineOrmMappingsPass;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

/** Optional base of a module bundle: loads config/services.yaml and maps the entities of the existing folders. */
abstract class AbstractModuleBundle extends AbstractBundle
{
    public function build(ContainerBuilder $container): void
    {
        parent::build($container);

        $directories = [];
        foreach ($this->entityDirectories() as $directory) {
            if (is_dir($this->getPath() . '/' . $directory)) {
                $directories[] = $this->getPath() . '/' . $directory;
            }
        }
        if ($directories !== []) {
            $container->addCompilerPass(DoctrineOrmMappingsPass::createAttributeMappingDriver([$this->getNamespace() . '\\'], $directories));
        }
    }

    /** @param array<string, mixed> $config */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        if (is_file($this->getPath() . '/config/services.yaml')) {
            $container->import($this->getPath() . '/config/services.yaml');
        }
    }

    /** @return list<string> folders with entities, relative to the package; only existing ones are mapped */
    protected function entityDirectories(): array
    {
        return ['src'];
    }
}
