<?php

declare(strict_types=1);

namespace Sitegeist\LostInTranslation\Infrastructure\ContentRepository;

use False\Properties;
use Neos\ContentRepository\Core\Dimension\ContentDimension;
use Neos\ContentRepository\Core\DimensionSpace\OriginDimensionSpacePoint;
use Neos\Flow\Annotations as Flow;
use Neos\ContentRepository\Core\DimensionSpace\DimensionSpacePoint;
use Neos\ContentRepository\Core\Projection\ContentGraph\PropertyCollection;
use Neos\ContentRepository\Core\NodeType\NodeType;
use Neos\Neos\Utility\NodeUriPathSegmentGenerator;
use Sitegeist\LostInTranslation\Domain\Directive\DimensionValueDirectiveFactory;
use Sitegeist\LostInTranslation\Domain\Directive\NodeTypeTranslationDirectiveFactory;
use Sitegeist\LostInTranslation\Domain\Directive\TranslatablePropertyName;
use Sitegeist\LostInTranslation\Domain\PropertyTranslationServiceInterface;
use Sitegeist\LostInTranslation\Domain\TranslationServiceInterface;
use Sitegeist\LostInTranslation\Utility\ArrayFlatteningUtility;
use Sitegeist\LostInTranslation\Utility\PlainTextTranslationUtility;

class PropertyTranslationService implements PropertyTranslationServiceInterface
{
    public function __construct(
        private readonly ContentDimension $languageDimension,
        private readonly DimensionValueDirectiveFactory $dimensionValueDirectiveFactory,
        private readonly NodeTypeTranslationDirectiveFactory $nodeTypeTranslationDirectiveFactory,
        private readonly TranslationServiceInterface $translationService,
        private readonly NodeUriPathSegmentGenerator $nodeUriPathSegmentGenerator,
    ) {
    }

    /**
     * @return null|array<string, mixed>
     */
    public function translateProperties(
        PropertyCollection $properties,
        NodeType $nodeType,
        OriginDimensionSpacePoint $source,
        OriginDimensionSpacePoint $target,
    ): ?array {

        $nodetypeTranslationDirective = $this->nodeTypeTranslationDirectiveFactory->createForNodeType($nodeType);

        if ($nodetypeTranslationDirective->enabled === false) {
            return null;
        }

        $sourceDimensionDirective = $this->dimensionValueDirectiveFactory->tryCreateForDimensionAndOriginDimensionSpacePoint($this->languageDimension, $source);
        $targetDimensionDirective = $this->dimensionValueDirectiveFactory->tryCreateForDimensionAndOriginDimensionSpacePoint($this->languageDimension, $target);

        $sourceDeeplLanguage = $sourceDimensionDirective->deeplSourceId;
        $targetDeeplLanguage = $targetDimensionDirective->deeplTargetId;

        if ($sourceDeeplLanguage === null || $targetDeeplLanguage === null) {
            return null;
        }

        /** @var array<non-empty-string, string|array<non-empty-string, string>> $propertiesToTranslate */
        $propertiesToTranslate = [];
        foreach ($nodetypeTranslationDirective->translatablePropertyNames as $translatablePropertyName) {
            if ($properties->offsetExists($translatablePropertyName->propertyName)) {
                $propertyName = $translatablePropertyName->propertyName->value;
                $sourceValue = $properties->offsetGet($translatablePropertyName->propertyName);
                if (empty($sourceValue) || (is_string($sourceValue) && trim($sourceValue) === '')) {
                    continue;
                }
                assert($propertyName !== '');
                if (is_object($sourceValue) && ($connector = $translatablePropertyName->translationConnector)) {
                    $propertiesToTranslate[$propertyName] = $connector->extractTranslations($sourceValue);
                } elseif (is_string($sourceValue)) {
                    $propertiesToTranslate[$propertyName] = $sourceValue;
                }
            }
        }

        if (empty($propertiesToTranslate)) {
            return null;
        }

        if (count($propertiesToTranslate) > 0) {
            $propertiesToTranslateDeflated = ArrayFlatteningUtility::deflate($propertiesToTranslate);
            $propertiesToTranslateEncoded = PlainTextTranslationUtility::encodePlainTextProperties(
                $propertiesToTranslateDeflated,
                $nodetypeTranslationDirective->translatablePropertyNames
            );
            /** @var array<non-empty-string, string> $translatedPropertiesDeflated */
            $translatedPropertiesDeflated = $this->translationService->translate(
                $propertiesToTranslateEncoded,
                $targetDeeplLanguage,
                $sourceDeeplLanguage,
            );
            /** @var array<non-empty-string, string> $translatedPropertiesDecoded */
            $translatedPropertiesDecoded = PlainTextTranslationUtility::decodePlainTextProperties(
                $translatedPropertiesDeflated,
                $nodetypeTranslationDirective->translatablePropertyNames
            );
            $translatedProperties = ArrayFlatteningUtility::enflate($translatedPropertiesDecoded);
        } else {
            $translatedProperties = [];
        }

        if (empty($translatedProperties)) {
            return null;
        }

        $modifiedProperties = [];
        foreach ($translatedProperties as $propertyName => $translatedValue) {
            $targetValue = null;
            // Make sure the uriPathSegment is valid
            if ($propertyName === 'uriPathSegment' && is_string($translatedValue) && !preg_match('/^[a-z0-9\-]+$/i', $translatedValue)) {
                $translatedValue = $this->nodeUriPathSegmentGenerator->generateUriPathSegment(null, $translatedValue);
            }
            if (is_array($translatedValue)) {
                $translatablePropertyName = $nodetypeTranslationDirective->translatablePropertyNames->findByName($propertyName);
                if (
                    $translatablePropertyName instanceof TranslatablePropertyName
                    && $connector = $translatablePropertyName->translationConnector
                ) {
                    $sourceValue = $properties->offsetGet($propertyName);
                    if (is_object($sourceValue)) {
                        $targetValue = $connector->applyTranslations($sourceValue, $translatedValue);
                    }
                }
            } else {
                $targetValue = $translatedValue;
            }
            if ($targetValue !== null) {
                $modifiedProperties[$propertyName] = $targetValue;
            }
        }

        return $modifiedProperties;
    }
}
