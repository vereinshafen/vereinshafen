<?php

namespace Vereinshafen\Core\Tests\Support;

use LogicException;
use ReflectionMethod;
use Symfony\Component\Config\Definition\ConfigurationInterface;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\ConfigurationExtensionInterface;
use Throwable;
use Vereinshafen\Core\Environment\Setting;
use Vereinshafen\Core\Kernel;

/**
 * Every setting the product reads (DOC-02), taken from the application itself, never from a list: the environment
 * variables of a fresh build of the container for `prod`, without those Symfony itself declares, and the settings
 * the product reads outside the container.
 */
final class SettingsCensus
{
    /** @return list<string> */
    public static function variables(string $projectDir): array
    {
        $kernel = new Kernel('prod', false);
        if ($kernel->getProjectDir() !== $projectDir) {
            throw new LogicException(sprintf('The kernel belongs to %s, not to %s.', $kernel->getProjectDir(), $projectDir));
        }
        $cacheDir = $kernel->getCacheDir();
        $cacheExisted = is_dir($cacheDir);
        try {
            (new ReflectionMethod($kernel, 'initializeBundles'))->invoke($kernel);
            $builder = (new ReflectionMethod($kernel, 'buildContainer'))->invoke($kernel);
            if (!$builder instanceof ContainerBuilder) {
                throw new LogicException('The kernel built no container.');
            }
            $builder->getCompilerPassConfig()->setRemovingPasses([]);
            $builder->compile();

            $used = [];
            foreach (array_keys($builder->getEnvCounters()) as $key) {
                $used[] = self::bare((string) $key);
            }
            $own = self::symfonysOwn($kernel, $builder);
        } finally {
            // Building the container makes the cache folder of the build; one that was not there goes again.
            if (!$cacheExisted && is_dir($cacheDir) && (scandir($cacheDir) ?: []) === ['.', '..']) {
                rmdir($cacheDir);
            }
        }

        $variables = array_diff(array_filter($used, static fn(string $name): bool => $name !== ''), $own);
        foreach (Setting::cases() as $setting) {
            $variables[] = $setting->value;
        }
        $variables = array_values(array_unique($variables));
        sort($variables);

        return $variables;
    }

    /**
     * The variables Symfony declares itself: in the kernel parameters and in the defaults of each bundle's configuration.
     *
     * @return list<string>
     */
    private static function symfonysOwn(Kernel $kernel, ContainerBuilder $builder): array
    {
        $parameters = (new ReflectionMethod($kernel, 'getKernelParameters'))->invoke($kernel);
        $own = self::references($parameters);
        foreach ($kernel->getBundles() as $bundle) {
            $extension = $bundle->getContainerExtension();
            if ($extension === null) {
                continue;
            }
            $configuration = $extension instanceof ConfigurationInterface ? $extension : null;
            if ($configuration === null && $extension instanceof ConfigurationExtensionInterface) {
                $configuration = $extension->getConfiguration([], new ContainerBuilder($builder->getParameterBag()));
            }
            if (!$configuration instanceof ConfigurationInterface) {
                continue;
            }
            try {
                $defaults = (new Processor())->processConfiguration($configuration, [[]]);
            } catch (Throwable) {
                // A bundle whose configuration has required parts has no defaults to read.
                continue;
            }
            $own = [...$own, ...self::references($defaults)];
        }

        return array_values(array_unique($own));
    }

    /** @return list<string> */
    private static function references(mixed $value): array
    {
        if (is_array($value)) {
            $found = [];
            foreach ($value as $key => $item) {
                $found = [...$found, ...self::references($key), ...self::references($item)];
            }

            return $found;
        }
        if (!is_string($value) || preg_match_all('/%env\(([^)%]+)\)%/', $value, $matches) === 0) {
            return [];
        }

        return array_map(self::bare(...), $matches[1]);
    }

    /** The name of the variable in an env reference with processors, such as `default::NAME` or `resolve:NAME`. */
    private static function bare(string $reference): string
    {
        return substr($reference, (int) strrpos(':' . $reference, ':'));
    }
}
