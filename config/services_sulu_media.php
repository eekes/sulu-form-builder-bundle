<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Eekes\Sulu\FormBuilderBundle\Application\Rendering\UnlockedFileResolverInterface;
use Eekes\Sulu\FormBuilderBundle\Infrastructure\Sulu\Media\SuluMediaFileResolver;

// Loaded only when Sulu's media bundle is registered: the file a form unlocks is a media item.
return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    $services->set(SuluMediaFileResolver::class)
        ->args([service('sulu_media.media_manager')]);
    $services->alias(UnlockedFileResolverInterface::class, SuluMediaFileResolver::class);
};
