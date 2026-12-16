<?php

declare(strict_types=1);

namespace Sitegeist\LostInTranslation\Domain\Repository;

use Neos\Flow\Annotations as Flow;
use Neos\Flow\Persistence\Repository;
use Sitegeist\LostInTranslation\Domain\Model\Glossary;
use Sitegeist\LostInTranslation\Domain\Model\GlossaryEntry;

/**
 * @Flow\Scope("singleton")
 * @phpstan-ignore missingType.generics
 */
class GlossaryEntryRepository extends Repository
{
}
