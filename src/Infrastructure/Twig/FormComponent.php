<?php

declare(strict_types=1);

namespace Eekes\Sulu\FormBuilderBundle\Infrastructure\Twig;

use Eekes\Sulu\FormBuilderBundle\Domain\Model\FormDefinition;

/**
 * <twig:EekesFormBuilder:Form form="contact"/>, for projects that use Twig components. Only
 * registered when symfony/ux-twig-component is installed; it renders exactly what
 * {{ eekes_form('contact') }} renders.
 */
final class FormComponent
{
    public const string NAME = 'EekesFormBuilder:Form';

    /**
     * A form key, id or resolved definition (e.g. from a single_eekes_form_selection property).
     */
    public FormDefinition|string|int|null $form = null;

    /**
     * What the embed tells the form, e.g. {download_name: 'Checklist'}; see eekes_form().
     *
     * @var null|array<string, null|bool|float|int|string>
     */
    public ?array $context = null;

    /**
     * The id of the media file the form hands out once it was sent.
     */
    public int|string|null $unlock = null;
}
