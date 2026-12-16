<?php

declare(strict_types=1);

namespace Sitegeist\LostInTranslation\Domain;

use Neos\ContentRepository\Core\DimensionSpace\OriginDimensionSpacePoint;
use Neos\ContentRepository\Core\NodeType\NodeType;

interface PropertyTranslationServiceInterface
{
    /**
     * @return null|array<string, mixed> Translated properties
     */
    public function translateProperties(
        array $properties,
        NodeType $nodeType,
        OriginDimensionSpacePoint $source,
        OriginDimensionSpacePoint $target
    ): ?array;
}
