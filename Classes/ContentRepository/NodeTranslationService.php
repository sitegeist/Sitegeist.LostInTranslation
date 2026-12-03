<?php

declare(strict_types=1);

namespace Sitegeist\LostInTranslation\ContentRepository;

use Neos\ContentRepository\Domain\Model\NodeInterface;
use Neos\ContentRepository\Domain\Model\Workspace;
use Neos\ContentRepository\Domain\Service\Context;
use Neos\ContentRepository\Domain\Service\ContextFactoryInterface;
use Neos\Flow\Annotations as Flow;
use Neos\Flow\Persistence\Doctrine\PersistenceManager;
use Neos\Flow\Persistence\Exception\IllegalObjectTypeException;
use Neos\Neos\Service\PublishingService;
use Neos\Neos\Utility\NodeUriPathSegmentGenerator;
use Sitegeist\LostInTranslation\Domain\TranslatableProperty\TranslatablePropertyNamesFactory;
use Sitegeist\LostInTranslation\Domain\TranslationFailedException;
use Sitegeist\LostInTranslation\Domain\TranslationServiceInterface;
use Sitegeist\LostInTranslation\Utility\ArrayFlatteningUtility;
use Sitegeist\LostInTranslation\Utility\PlainTextTranslationUtility;

/**
 * @Flow\Scope("singleton")
 */
class NodeTranslationService
{
    public const TRANSLATION_STRATEGY_ONCE = 'once';
    public const TRANSLATION_STRATEGY_SYNC = 'sync';
    public const TRANSLATION_STRATEGY_NONE = 'none';

    /**
     * @Flow\Inject
     * @var TranslationServiceInterface
     */
    protected $translationService;

    /**
     * @Flow\Inject
     * @var PublishingService
     */
    protected $publishingService;

    /**
     * @Flow\InjectConfiguration(path="nodeTranslation.enabled")
     * @var bool
     */
    protected $enabled;

    /**
     * @Flow\InjectConfiguration(path="nodeTranslation.translateInlineEditables")
     * @var bool
     */
    protected $translateRichtextProperties;

    /**
     * @Flow\InjectConfiguration(path="nodeTranslation.languageDimensionName")
     * @var string
     */
    protected $languageDimensionName;

    /**
     * @Flow\InjectConfiguration(path="nodeTranslation.skipAuthorizationChecks")
     * @var bool
     */
    protected $skipAuthorizationChecks;

    /**
     * @Flow\InjectConfiguration(path="nodeTranslation.excludedNodePaths")
     * @var array<string>
     */
    protected $excludedNodePaths = [];

    /**
     * @Flow\InjectConfiguration(package="Neos.ContentRepository", path="contentDimensions")
     * @var array<string,array{'default': string, 'defaultPreset': string, 'presets': array<string,mixed> }>
     */
    protected $contentDimensionConfiguration;

    /**
     * @var Context[]
     */
    protected $contextFirstLevelCache = [];

    /**
     * @Flow\Inject
     * @var ContextFactoryInterface
     */
    protected $contextFactory;

    /**
     * @Flow\Inject
     * @var \Neos\Flow\Security\Context
     */
    protected $securityContext;

    /**
     * @Flow\Inject
     * @var NodeUriPathSegmentGenerator
     */
    protected $nodeUriPathSegmentGenerator;

    /**
     * @Flow\Inject
     * @var TranslatablePropertyNamesFactory
     */
    protected $translatablePropertiesFactory;

    /**
     * This is an internal property and should always be 'live'.
     * Its only purpose is to be overridden in functional testing.
     *
     * @var string
     */
    protected $liveWorkspaceName = 'live';

    /**
     * @Flow\Inject
     * @var PersistenceManager
     */
    protected $persistenceManager;

    /**
     * If nodes are moved in Neos, then it will move node variants in other dimensions
     * as well. As we already move nodes when we sync, we don't want this behaviour
     * twice. With this property and the respective aspect, we prevent that.
     *
     * @var bool
     */
    protected bool $recursionPreventionEnabled = true;

    /**
     * @var array<string, array<string, array<string, NodeInterface>>>
     */
    protected array $nodesToBeTranslated = [];

    protected bool $translationOnAdoptionSuspended = false;

    /**
     * Runs $callback without translating the nodes it adopts, so the editor can decide about the translation afterwards.
     *
     * @template T
     * @param \Closure(): T $callback
     * @return T
     */
    public function withoutTranslationOnAdoption(\Closure $callback): mixed
    {
        $previousValue = $this->translationOnAdoptionSuspended;
        $this->translationOnAdoptionSuspended = true;
        try {
            return $callback();
        } finally {
            $this->translationOnAdoptionSuspended = $previousValue;
        }
    }

    /**
     * @param NodeInterface $node
     * @param Context $context
     * @param bool $recursive
     * @return void
     */
    public function afterAdoptNode(NodeInterface $node, Context $context, bool $recursive): void
    {
        if (!$this->enabled || $this->translationOnAdoptionSuspended) {
            return;
        }

        if (!$this->isAutomaticTranslationEnabledForNode($node)) {
            return;
        }

        $targetDimensionValue = $context->getTargetDimensions()[$this->languageDimensionName];
        $languagePreset = $this->contentDimensionConfiguration[$this->languageDimensionName]['presets'][$targetDimensionValue];
        $translationStrategy = $languagePreset['options']['translationStrategy'] ?? self::TRANSLATION_STRATEGY_ONCE;
        if ($translationStrategy !== self::TRANSLATION_STRATEGY_ONCE) {
            return;
        }

        $this->recursionPreventionEnabled = false;
        try {
            $adoptedNode = $context->getNodeByIdentifier((string)$node->getIdentifier());
            if ($adoptedNode instanceof NodeInterface) {
                $this->translateNode($node, $adoptedNode, $context);
            }
        } finally {
            $this->recursionPreventionEnabled = true;
        }
    }

    /**
     * @param  NodeInterface  $node
     * @param  Workspace  $workspace
     * @return void
     */
    public function collectNodesToBeTranslated(NodeInterface $node, Workspace $workspace): void
    {
        if (!$this->enabled) {
            return;
        }

        if ($workspace->getName() !== $this->liveWorkspaceName) {
            return;
        }

        if (!$this->isAutomaticTranslationEnabledForNode($node)) {
            return;
        }

        $nodeSourceDimensionValue = $node->getContext()->getTargetDimensions()[$this->languageDimensionName];
        $defaultPreset = $this->contentDimensionConfiguration[$this->languageDimensionName]['defaultPreset'];

        if ($nodeSourceDimensionValue !== $defaultPreset) {
            return;
        }

        $this->nodesToBeTranslated[$workspace->getName()][$nodeSourceDimensionValue][$node->getIdentifier()] = $node;
    }

    /**
     * @return void
     * @throws IllegalObjectTypeException|\Exception
     */
    public function translateNodes(): void
    {
        /**
         * @var string $workspaceName
         * @var array<string, array<string, NodeInterface>> $nodesByWorkspace
         */
        foreach ($this->nodesToBeTranslated as $workspaceName => $nodesByWorkspace) {
            /**
             * @var array<string, NodeInterface> $nodesByLanguageDimensionValue
             */
            foreach ($nodesByWorkspace as $nodesByLanguageDimensionValue) {
                foreach ($nodesByLanguageDimensionValue as $node) {
                    if ($this->skipAuthorizationChecks) {
                        $this->securityContext->withoutAuthorizationChecks(function () use ($node, $workspaceName) {
                            $this->syncNode($node, $workspaceName);
                        });
                    } else {
                        $this->syncNode($node, $workspaceName);
                    }
                }
            }
        }

        $this->nodesToBeTranslated = [];
        $this->persistenceManager->persistAll();
    }

    /**
     * All translatable properties from the source node are collected and passed translated via deepl and
     * applied to the target node
     *
     * @param NodeInterface $sourceNode
     * @param NodeInterface $targetNode
     * @param Context $context
     * @return void
     */
    public function translateNode(NodeInterface $sourceNode, NodeInterface $targetNode, Context $context): void
    {
        $this->translateNodeProperties($sourceNode, $targetNode, $context, false);
    }

    /**
     * Whether translateCopiedNode() would translate a node copied from $sourceNode into the dimension of $copiedNode.
     */
    public function canTranslateCopiedNode(NodeInterface $sourceNode, NodeInterface $copiedNode): bool
    {
        if (!$this->enabled) {
            return false;
        }

        $sourceDimensionValue = $sourceNode->getContext()->getTargetDimensions()[$this->languageDimensionName] ?? null;
        $targetDimensionValue = $copiedNode->getContext()->getTargetDimensions()[$this->languageDimensionName] ?? null;
        if ($sourceDimensionValue === null || $targetDimensionValue === null || $sourceDimensionValue === $targetDimensionValue) {
            return false;
        }

        $targetLanguagePreset = $this->contentDimensionConfiguration[$this->languageDimensionName]['presets'][$targetDimensionValue];
        $translationStrategy = $targetLanguagePreset['options']['translationStrategy'] ?? self::TRANSLATION_STRATEGY_ONCE;
        if ($translationStrategy === self::TRANSLATION_STRATEGY_NONE) {
            return false;
        }

        [$sourceLanguage, $targetLanguage] = $this->resolveDeepLLanguages($sourceDimensionValue, $targetDimensionValue);
        return $sourceLanguage !== '' && $targetLanguage !== '' && $sourceLanguage !== $targetLanguage;
    }

    /**
     * Translates a node copied from another language dimension, including all its descendants.
     *
     * A copy keeps the node names of its originals but not always their identifiers, so descendants are paired by
     * name. A node whose translation fails keeps the source texts and is returned, so the caller can report it.
     *
     * @param NodeInterface $sourceNode
     * @param NodeInterface $copiedNode
     * @return NodeInterface[] the copied nodes whose translation failed
     */
    public function translateCopiedNode(NodeInterface $sourceNode, NodeInterface $copiedNode): array
    {
        if (!$this->canTranslateCopiedNode($sourceNode, $copiedNode)) {
            return [];
        }

        return $this->translateCopiedNodeRecursively($sourceNode, $copiedNode);
    }

    /**
     * @param NodeInterface $sourceNode
     * @param NodeInterface $copiedNode
     * @return NodeInterface[]
     */
    protected function translateCopiedNodeRecursively(NodeInterface $sourceNode, NodeInterface $copiedNode): array
    {
        $failedNodes = $this->translateNodeOrReportFailure($sourceNode, $copiedNode);

        foreach ($sourceNode->getChildNodes() as $sourceChildNode) {
            $copiedChildNode = $copiedNode->getNode($sourceChildNode->getName());
            if ($copiedChildNode instanceof NodeInterface) {
                array_push($failedNodes, ...$this->translateCopiedNodeRecursively($sourceChildNode, $copiedChildNode));
            }
        }

        return $failedNodes;
    }

    /**
     * Whether translateAdoptedNode() would translate a node adopted from $sourceNode into the dimension of $adoptedNode.
     *
     * Only the `once` strategy translates on adoption; `sync` translates when the source is published to live.
     */
    public function canTranslateAdoptedNode(NodeInterface $sourceNode, NodeInterface $adoptedNode): bool
    {
        if (!$this->canTranslateCopiedNode($sourceNode, $adoptedNode)) {
            return false;
        }

        $targetDimensionValue = $adoptedNode->getContext()->getTargetDimensions()[$this->languageDimensionName];
        $targetLanguagePreset = $this->contentDimensionConfiguration[$this->languageDimensionName]['presets'][$targetDimensionValue];
        $translationStrategy = $targetLanguagePreset['options']['translationStrategy'] ?? self::TRANSLATION_STRATEGY_ONCE;
        return $translationStrategy === self::TRANSLATION_STRATEGY_ONCE;
    }

    /**
     * Translates a node variant that was adopted from another language dimension together with its content.
     *
     * Adoption copies only the non-aggregate descendants, so child documents are left alone: in the target dimension
     * they are either missing or variants with content of their own. Variants share the identifier of their source.
     *
     * @return NodeInterface[] the adopted nodes whose translation failed
     */
    public function translateAdoptedNode(NodeInterface $sourceNode, NodeInterface $adoptedNode): array
    {
        if (!$this->canTranslateAdoptedNode($sourceNode, $adoptedNode)) {
            return [];
        }

        return $this->translateAdoptedNodeRecursively($sourceNode, $adoptedNode);
    }

    /**
     * @return NodeInterface[]
     */
    protected function translateAdoptedNodeRecursively(NodeInterface $sourceNode, NodeInterface $adoptedNode): array
    {
        $failedNodes = $this->translateNodeOrReportFailure($sourceNode, $adoptedNode);

        foreach ($sourceNode->getChildNodes() as $sourceChildNode) {
            if ($sourceChildNode->getNodeType()->isAggregate()) {
                continue;
            }
            $adoptedChildNode = $adoptedNode->getContext()->getNodeByIdentifier($sourceChildNode->getIdentifier());
            if ($adoptedChildNode instanceof NodeInterface) {
                array_push($failedNodes, ...$this->translateAdoptedNodeRecursively($sourceChildNode, $adoptedChildNode));
            }
        }

        return $failedNodes;
    }

    /**
     * @return NodeInterface[] $targetNode if its translation failed, otherwise nothing
     */
    protected function translateNodeOrReportFailure(NodeInterface $sourceNode, NodeInterface $targetNode): array
    {
        if (!$this->isAutomaticTranslationEnabledForNode($targetNode)) {
            return [];
        }

        try {
            $this->translateNodeProperties($sourceNode, $targetNode, $targetNode->getContext(), true);
        } catch (TranslationFailedException) {
            return [$targetNode];
        }

        return [];
    }

    /**
     * The label of the language preset the node is in, for messages to the editor.
     */
    public function getLanguageLabel(NodeInterface $node): string
    {
        $dimensionValue = (string) ($node->getContext()->getTargetDimensions()[$this->languageDimensionName] ?? '');
        $label = $this->contentDimensionConfiguration[$this->languageDimensionName]['presets'][$dimensionValue]['label'] ?? null;
        return is_string($label) ? $label : $dimensionValue;
    }

    /**
     * A preset's `deeplLanguage` option overrides the language derived from the dimension value; a value of the form
     * "source:target" names different DeepL languages for the two directions.
     *
     * @return array{0: string, 1: string} the DeepL source and target language
     */
    protected function resolveDeepLLanguages(string $sourceDimensionValue, string $targetDimensionValue): array
    {
        $sourceLanguage = explode('_', $sourceDimensionValue)[0];
        $targetLanguage = explode('_', $targetDimensionValue)[0];

        $sourceLanguagePreset = $this->contentDimensionConfiguration[$this->languageDimensionName]['presets'][$sourceDimensionValue];
        $targetLanguagePreset = $this->contentDimensionConfiguration[$this->languageDimensionName]['presets'][$targetDimensionValue];

        if (array_key_exists('options', $sourceLanguagePreset) && array_key_exists('deeplLanguage', $sourceLanguagePreset['options'])) {
            $sourceLanguage = $sourceLanguagePreset['options']['deeplLanguage'];
            if (str_contains($sourceLanguage, ':')) {
                $sourceLanguageParts = explode(':', $sourceLanguage, 2);
                $sourceLanguage = $sourceLanguageParts[0];
            }
        }

        if (array_key_exists('options', $targetLanguagePreset) && array_key_exists('deeplLanguage', $targetLanguagePreset['options'])) {
            $targetLanguage = $targetLanguagePreset['options']['deeplLanguage'];
            if (str_contains($targetLanguage, ':')) {
                $targetLanguageParts = explode(':', $targetLanguage, 2);
                $targetLanguage = $targetLanguageParts[1];
            }
        }

        return [$sourceLanguage, $targetLanguage];
    }

    protected function isAutomaticTranslationEnabledForNode(NodeInterface $node): bool
    {
        foreach ($this->excludedNodePaths as $excludedNodePath) {
            if (str_starts_with($node->getPath(), $excludedNodePath)) {
                return false;
            }
        }

        return (bool) ($node->getNodeType()->getConfiguration('options.automaticTranslation') ?? true);
    }

    /**
     * @param NodeInterface $sourceNode
     * @param NodeInterface $targetNode
     * @param Context $context
     * @param bool $failOnError
     * @return void
     * @throws TranslationFailedException only if $failOnError is set
     */
    protected function translateNodeProperties(
        NodeInterface $sourceNode,
        NodeInterface $targetNode,
        Context $context,
        bool $failOnError,
    ): void {
        $translatableProperties = $this->translatablePropertiesFactory->createForNodeType($sourceNode->getNodeType());

        $sourceDimensionValue = $sourceNode->getContext()->getTargetDimensions()[$this->languageDimensionName];
        $targetDimensionValue = $context->getTargetDimensions()[$this->languageDimensionName];

        [$sourceLanguage, $targetLanguage] = $this->resolveDeepLLanguages($sourceDimensionValue, $targetDimensionValue);
        if (empty($sourceLanguage) || empty($targetLanguage) || ($sourceLanguage == $targetLanguage)) {
            return;
        }

        // The "true" here is necessary to receive referenced nodes just as identifiers and not as objects!
        /** @phpstan-ignore arguments.count */
        $properties = (array)$sourceNode->getProperties(true);
        $propertiesToTranslate = [];

        foreach ($properties as $propertyName => $propertyValue) {
            if (empty($propertyValue)) {
                continue;
            }
            assert($propertyName !== '');
            assert($propertyValue !== '');
            if (!$translatableProperties->isTranslatable($propertyName)) {
                continue;
            }
            if (is_string($propertyValue) && trim(strip_tags($propertyValue)) === "") {
                continue;
            }
            if ($connector = $translatableProperties->getTranslationObjectConnector($propertyName)) {
                $propertiesToTranslate[$propertyName] = $connector->extractTranslations($propertyValue);
                unset($properties[$propertyName]);
            } else {
                $propertiesToTranslate[$propertyName] = $propertyValue;
                unset($properties[$propertyName]);
            }
        }

        if (count($propertiesToTranslate) > 0) {
            $propertiesToTranslateDeflated = ArrayFlatteningUtility::deflate($propertiesToTranslate);
            $propertiesToTranslateEncoded = PlainTextTranslationUtility::encodePlainTextProperties(
                $propertiesToTranslateDeflated,
                $translatableProperties
            );
            /** @var array<non-empty-string, string> $translatedPropertiesDeflated */
            $translatedPropertiesDeflated = $failOnError
                ? $this->translationService->translateOrFail(
                    $propertiesToTranslateEncoded,
                    $targetLanguage,
                    $sourceLanguage,
                )
                : $this->translationService->translate(
                    $propertiesToTranslateEncoded,
                    $targetLanguage,
                    $sourceLanguage,
                );
            $translatedPropertiesDecoded = PlainTextTranslationUtility::decodePlainTextProperties(
                $translatedPropertiesDeflated,
                $translatableProperties
            );
            /** @var array<non-empty-string, string> $translatedPropertiesDecoded */
            $translatedProperties = ArrayFlatteningUtility::enflate($translatedPropertiesDecoded);
            $properties = array_merge($translatedProperties, $properties);
        } else {
            $translatedProperties = [];
        }

        foreach ($properties as $propertyName => $propertyValue) {
            // Make sure the uriPathSegment is valid
            if ($propertyName === 'uriPathSegment' && !preg_match('/^[a-z0-9\-]+$/i', $propertyValue)) {
                $propertyValue = $this->nodeUriPathSegmentGenerator->generateUriPathSegment(null, $propertyValue);
            }
            if (is_array($propertyValue)) {
                $targetValue = $sourceNode->getProperty($propertyName);
                if ($connector = $translatableProperties->getTranslationObjectConnector($propertyName)) {
                    if (is_object($targetValue)) {
                        $targetValue = $connector->applyTranslations($targetValue, $propertyValue);
                    }
                }
            } else {
                $targetValue = $propertyValue;
            }
            if ($targetNode->getProperty($propertyName) !== $targetValue) {
                $targetNode->setProperty($propertyName, $targetValue);
            }
        }
    }

    /**
     * @param string $language
     * @param string $workspaceName
     * @return Context
     */
    public function getContextForLanguageDimensionAndWorkspaceName(string $language, string $workspaceName = 'live'): Context
    {
        $dimensionAndWorkspaceIdentifierHash = md5(trim($language . $workspaceName));

        if (array_key_exists($dimensionAndWorkspaceIdentifierHash, $this->contextFirstLevelCache)) {
            return $this->contextFirstLevelCache[$dimensionAndWorkspaceIdentifierHash];
        }

        return $this->contextFirstLevelCache[$dimensionAndWorkspaceIdentifierHash] = $this->contextFactory->create(
            array(
                'workspaceName' => $workspaceName,
                'invisibleContentShown' => true,
                'removedContentShown' => true,
                'inaccessibleContentShown' => true,
                'dimensions' => array(
                    $this->languageDimensionName => array($language),
                ),
                'targetDimensions' => array(
                    $this->languageDimensionName => $language,
                ),
            )
        );
    }

    /**
     * Checks the requirements if a node can be synchronised and executes the sync.
     *
     * @param  NodeInterface  $sourceNode
     * @param  string  $workspaceName
     * @param  string|null  $targetPresetIdentifier Restrict syncing to only one language preset
     * @param  bool  $force Omits checking the translation strategy
     * @return void
     */
    public function syncNode(NodeInterface $sourceNode, string $workspaceName = 'live', ?string $targetPresetIdentifier = null, bool $force = false): void
    {
        $isAutomaticTranslationEnabledForNodeType = $sourceNode->getNodeType()->getConfiguration('options.automaticTranslation') ?? true;
        if (!$isAutomaticTranslationEnabledForNodeType) {
            return;
        }

        $nodeSourceDimensionValue = $sourceNode->getContext()->getTargetDimensions()[$this->languageDimensionName];
        $defaultPreset = $this->contentDimensionConfiguration[$this->languageDimensionName]['defaultPreset'];

        if ($nodeSourceDimensionValue !== $defaultPreset) {
            return;
        }

        $this->recursionPreventionEnabled = false;
        foreach ($this->contentDimensionConfiguration[$this->languageDimensionName]['presets'] as $presetIdentifier => $languagePreset) {
            if ($nodeSourceDimensionValue === $presetIdentifier) {
                continue;
            }

            if ($targetPresetIdentifier && $targetPresetIdentifier !== $presetIdentifier) {
                continue;
            }

            $translationStrategy = $languagePreset['options']['translationStrategy'] ?? null;
            if ($translationStrategy !== self::TRANSLATION_STRATEGY_SYNC && !$force) {
                continue;
            }
            if (!$sourceNode->isRemoved()) {
                $context = $this->getContextForLanguageDimensionAndWorkspaceName($presetIdentifier, $workspaceName);
                $context->getFirstLevelNodeCache()->flush();

                $targetNode = $context->adoptNode($sourceNode);

                // Move node if targetNode has no parent or node parents are not matching
                if (!$targetNode->getParent() || ($sourceNode->getParentPath() !== $targetNode->getParentPath())) {
                    $referenceNode = $context->getNodeByIdentifier($sourceNode->getParent()->getIdentifier());
                    if ($referenceNode instanceof NodeInterface) {
                        $targetNode->moveInto($referenceNode);
                    }
                }

                // Sync internal properties
                $targetNode->setNodeType($sourceNode->getNodeType());
                $targetNode->setHidden($sourceNode->isHidden());
                $targetNode->setHiddenInIndex($sourceNode->isHiddenInIndex());
                $targetNode->setHiddenBeforeDateTime($sourceNode->getHiddenBeforeDateTime());
                $targetNode->setHiddenAfterDateTime($sourceNode->getHiddenAfterDateTime());
                $targetNode->setIndex($sourceNode->getIndex());

                $this->translateNode($sourceNode, $targetNode, $context);

                $context->getFirstLevelNodeCache()->flush();
                $this->publishingService->publishNode($targetNode);
            } else {
                $removeContext = $this->getContextForLanguageDimensionAndWorkspaceName($presetIdentifier, $workspaceName);
                $targetNode = $removeContext->getNodeByIdentifier($sourceNode->getIdentifier());
                if ($targetNode !== null) {
                    $targetNode->setRemoved(true);
                }
            }
        }

        $this->recursionPreventionEnabled = true;
    }

    /**
     * @return bool
     */
    public function isRecursionPreventionEnabled(): bool
    {
        return $this->recursionPreventionEnabled;
    }

    public function resetContextCache(): void
    {
        $this->contextFirstLevelCache = [];
    }
}
