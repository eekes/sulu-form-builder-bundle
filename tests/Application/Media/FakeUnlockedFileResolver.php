<?php

declare(strict_types=1);

namespace Eekes\Sulu\FormBuilderBundle\Tests\Application\Media;

use Eekes\Sulu\FormBuilderBundle\Application\Rendering\UnlockedFile;
use Eekes\Sulu\FormBuilderBundle\Application\Rendering\UnlockedFileResolverInterface;

/**
 * Replaces the Sulu media resolver the way a project would, by aliasing the interface: media 404
 * does not exist, every other id is a PDF.
 */
final class FakeUnlockedFileResolver implements UnlockedFileResolverInterface
{
    public const int MISSING = 404;

    public function resolve(int $mediaId, string $locale): ?UnlockedFile
    {
        if ($mediaId === self::MISSING) {
            return null;
        }

        return new UnlockedFile(\sprintf('/media/%d/download/checklist-%d.pdf?v=1', $mediaId, $mediaId), 'Checklist '.$mediaId, 'application/pdf', 1024);
    }
}
