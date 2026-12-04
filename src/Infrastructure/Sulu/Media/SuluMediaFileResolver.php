<?php

declare(strict_types=1);

namespace Eekes\Sulu\FormBuilderBundle\Infrastructure\Sulu\Media;

use Eekes\Sulu\FormBuilderBundle\Application\Rendering\UnlockedFile;
use Eekes\Sulu\FormBuilderBundle\Application\Rendering\UnlockedFileResolverInterface;
use Sulu\Bundle\MediaBundle\Media\Exception\MediaNotFoundException;
use Sulu\Bundle\MediaBundle\Media\Manager\MediaManagerInterface;

/**
 * A Sulu media item, handed out at its own download URL.
 */
final readonly class SuluMediaFileResolver implements UnlockedFileResolverInterface
{
    public function __construct(
        private MediaManagerInterface $mediaManager,
    ) {
    }

    public function resolve(int $mediaId, string $locale): ?UnlockedFile
    {
        try {
            $media = $this->mediaManager->getById($mediaId, $locale);
        } catch (MediaNotFoundException) {
            return null;
        }

        $url = $media->getUrl();

        if ($url === '') {
            return null;
        }

        $title = $media->getTitle();
        $name = $media->getName();
        $size = $media->getSize();

        return new UnlockedFile(
            $url,
            $title !== null && $title !== '' ? $title : $name,
            $media->getMimeType(),
            $size,
        );
    }
}
