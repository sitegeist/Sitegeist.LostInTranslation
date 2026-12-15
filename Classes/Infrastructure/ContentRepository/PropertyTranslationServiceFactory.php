<?php

declare(strict_types=1);

namespace Sitegeist\LostInTranslation\Infrastructure\ContentRepository;

use Neos\ContentRepository\Core\ContentRepository;
use Neos\ContentRepository\Core\Dimension\ContentDimension;
use Neos\ContentRepository\Core\Dimension\ContentDimensionId;
use Neos\ContentRepository\Core\SharedModel\ContentRepository\ContentRepositoryId;
use Neos\ContentRepositoryRegistry\ContentRepositoryRegistry;
use Neos\Flow\Annotations as Flow;
use Neos\Neos\Utility\NodeUriPathSegmentGenerator;
use Sitegeist\LostInTranslation\Domain\Directive\DimensionValueDirectiveFactory;
use Sitegeist\LostInTranslation\Domain\Directive\NodeTypeTranslationDirectiveFactory;
use Sitegeist\LostInTranslation\Domain\PropertyTranslationServiceInterface;
use Sitegeist\LostInTranslation\Domain\TranslationServiceInterface;

#[Flow\Scope('singleton')]
class PropertyTranslationServiceFactory
{
    public function __construct(
        private readonly DimensionValueDirectiveFactory $dimensionValueDirectiveFactory,
        private readonly NodeTypeTranslationDirectiveFactory $nodeTypeTranslationDirectiveFactory,
        private readonly TranslationServiceInterface $translationService,
        private readonly NodeUriPathSegmentGenerator $nodeUriPathSegmentGenerator,
        private readonly ContentRepositoryRegistry $contentRepositoryRegistry,
    ) {
    }

    public function forCrIdAndLanguageDimensionName(ContentRepositoryId $crId, string $languageDimensionName): PropertyTranslationServiceInterface
    {
        $cr = $this->contentRepositoryRegistry->get($crId);
        if ($cr === null) {
            throw new \Exception(sprintf('Cr %s was not found', $languageDimensionName, $crId->value));
        }

        $dimension = $cr->getContentDimensionSource()->getDimension(new ContentDimensionId($languageDimensionName));
        if ($dimension === null) {
            throw new \Exception(sprintf('Language dimension %s was not found in content repository %s', $languageDimensionName, $cr->id->value));
        }

        return new PropertyTranslationService(
            $dimension,
            $this->dimensionValueDirectiveFactory,
            $this->nodeTypeTranslationDirectiveFactory,
            $this->translationService,
            $this->nodeUriPathSegmentGenerator,
        );
    }

    public function forLanguageDimension(ContentDimension $languageDimension): PropertyTranslationServiceInterface
    {
        return new PropertyTranslationService(
            $languageDimension,
            $this->dimensionValueDirectiveFactory,
            $this->nodeTypeTranslationDirectiveFactory,
            $this->translationService,
            $this->nodeUriPathSegmentGenerator,
        );
    }
}
