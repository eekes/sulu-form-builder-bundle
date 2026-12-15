<?php

declare(strict_types=1);

namespace Eekes\Sulu\FormBuilderBundle\Domain\Model;

/**
 * What a spam rule looks at.
 *
 * - keyword: a word or phrase in any answer, as a whole word; "*" stands for any letters
 * - email: an address, or a domain with its subdomains, in an e-mail field
 * - script: letters of a writing system (Cyrillic, Han, ...) the site does not expect
 * - links: the most links all answers together may hold
 */
enum SpamRuleType: string
{
    case Keyword = 'keyword';
    case Email = 'email';
    case Script = 'script';
    case Links = 'links';
}
