<?php

namespace Vereinshafen\Core\Module;

use InvalidArgumentException;
use ReflectionClass;
use Symfony\Component\AssetMapper\AssetMapperInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/** module_styles(): the URLs of assets/styles.css of each loaded module that has one; mapped_asset(path): the public URL of one mapped asset. */
final class ModuleStylesTwigExtension extends AbstractExtension
{
    public function __construct(private readonly ModuleSet $modules, private readonly AssetMapperInterface $assets)
    {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('module_styles', $this->styles(...)),
            new TwigFunction('mapped_asset', fn(string $path): string => $this->assets->getPublicPath($path) ?? throw new InvalidArgumentException(sprintf('Unknown asset "%s".', $path))),
        ];
    }

    /** @return list<string> */
    public function styles(): array
    {
        $styles = [];
        foreach ($this->modules->loaded() as $id => $manifest) {
            $root = dirname((string) (new ReflectionClass($manifest->bundle()))->getFileName(), 2);
            if (is_file($root . '/assets/styles.css')) {
                $url = $this->assets->getPublicPath($id . '/styles.css');
                if ($url !== null) {
                    $styles[] = $url;
                }
            }
        }

        return $styles;
    }
}
