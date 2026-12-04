<?php

declare(strict_types=1);

namespace Eekes\Sulu\FormBuilderBundle\Application\Integration;

/**
 * How a mapped value is written to the remote service, as the editor picks it per mapping:
 * "overwrite", "only fill when empty", "add to the list". An action declares the modes it
 * supports (IntegrationAction::$mappingModes); the first one is the default. The integration
 * reads the mode of a value with IntegrationRequest::mode().
 */
final readonly class MappingMode
{
    public const string KEY_PATTERN = '/^[a-z][a-z0-9_]{0,31}$/';

    /**
     * @param string $label translation key in the "admin" domain, or literal text
     * @param null|string $help a line under the select, e.g. what "append" does with a full field
     */
    public function __construct(
        public string $key,
        public string $label,
        public ?string $help = null,
    ) {
        if (preg_match(self::KEY_PATTERN, $key) !== 1) {
            throw new \InvalidArgumentException(\sprintf('A mapping mode key is lowercase letters, digits and underscores, "%s" given.', $key));
        }
    }
}
