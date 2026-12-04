<?php

declare(strict_types=1);

namespace Eekes\Sulu\FormBuilderBundle\Application\Rendering;

/**
 * The file a form hands out once it was sent: where to download it and what to call it.
 */
final readonly class UnlockedFile
{
    public function __construct(
        public string $url,
        public string $name,
        public ?string $mimeType = null,
        public ?int $size = null,
    ) {
    }
}
