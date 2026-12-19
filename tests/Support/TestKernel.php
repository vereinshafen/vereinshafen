<?php

namespace Vereinshafen\Core\Tests\Support;

use Symfony\Component\HttpKernel\Bundle\BundleInterface;
use Vereinshafen\Core\Kernel;
use Vereinshafen\Core\Module\ModuleSourceInterface;

/** The application of the module tests: its modules come from folders instead of Composer. */
final class TestKernel extends Kernel
{
    /** @var list<class-string<BundleInterface>> */
    private array $listedBundles = [];

    /**
     * Adds a bundle to the bundle list of the application, as Flex would do in config/bundles.php.
     *
     * @param class-string<BundleInterface> $bundle
     */
    public function listBundle(string $bundle): void
    {
        $this->listedBundles[] = $bundle;
    }

    public function moduleSource(): ModuleSourceInterface
    {
        return new FolderModuleSource($this->getProjectDir(), $this->dataDir());
    }

    protected function coreBundles(): iterable
    {
        yield from parent::coreBundles();
        foreach ($this->listedBundles as $bundle) {
            yield new $bundle();
        }
    }
}
