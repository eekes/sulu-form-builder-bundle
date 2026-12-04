<?php

declare(strict_types=1);

namespace Eekes\Sulu\FormBuilderBundle\Application\Rendering;

/**
 * Finds the file a form unlocks, by the media id the page passed as `unlock`.
 *
 * The default resolves a Sulu media item to its own URL. Replace it (alias this interface) to
 * hand out files another way, e.g. through a signed, expiring URL of your own.
 */
interface UnlockedFileResolverInterface
{
    /**
     * @return null|UnlockedFile null when there is no such file (deleted, no access)
     */
    public function resolve(int $mediaId, string $locale): ?UnlockedFile;
}
