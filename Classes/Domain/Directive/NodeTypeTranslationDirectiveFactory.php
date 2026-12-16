<?php

declare(strict_types=1);

namespace Sitegeist\LostInTranslation\Domain\Directive;

use Neos\ContentRepository\Core\NodeType\NodeType;
use Neos\ContentRepository\Domain\Model\NodeType as DomainNodeType;
use Neos\ContentRepository\Core\SharedModel\Node\PropertyName;
use Neos\ContentRepository\Core\SharedModel\Node\PropertyNames;
use Neos\Flow\Annotations as Flow;
use Neos\Flow\ObjectManagement\ObjectManagerInterface;
use Sitegeist\LostInTranslation\Domain\TranslationConnectorInterface;

class NodeTypeTranslationDirectiveFactory
{
    /**
     * @var bool
     * @Flow\InjectConfiguration(path="nodeTranslation.translateInlineEditables")
     */
    protected $translateInlineEditables;

    /**
     * @var bool
     * @Flow\InjectConfiguration(path="nodeTranslation.translateTypesWithConnectors")
     */
    protected $translateTypesWithConnectors;

    /**
     * @Flow\InjectConfiguration(path="nodeTranslation.translationConnectors")
     * @var array<class-string, class-string>
     */
    protected $translationConnectors;

    /**
     * @var string
     * @Flow\InjectConfiguration(path="nodeTranslation.defaultInlineEditableTranslationMode")
     */
    protected $defaultInlineEditableTranslationMode;

    /**
     * @var string
     * @Flow\InjectConfiguration(path="nodeTranslation.defaultNonInlineEditableTranslationMode")
     */
    protected $defaultNonInlineEditableTranslationMode;

    /**
     * @Flow\Inject
     * @var ObjectManagerInterface
     */
    protected $objectManager;

    /**
     * @var array<string, NodeTypeTranslationDirective>
     */
    protected $firstLevelCache = [];

    public function createForNodeType(NodeType $nodeType): NodeTypeTranslationDirective
    {
        if (array_key_exists($nodeType->name->value, $this->firstLevelCache)) {
            return $this->firstLevelCache[$nodeType->name->value];
        }

        $explicitConfiguration = $nodeType->getConfiguration('options.automaticTranslation');
        if (is_bool($explicitConfiguration) && $explicitConfiguration === false) {
            $propertyDefinitions = [];
        } else {
            $propertyDefinitions = $nodeType->getProperties();
        }

        $translateProperties = [];
        foreach ($propertyDefinitions as $propertyName => $propertyDefinition) {
            $type = $propertyDefinition['type'] ?? null;

            if (empty($type)) {
                continue;
            }

            $automaticTranslationIsEnabled = $propertyDefinition[ 'options' ][ 'automaticTranslation' ]  ?? null;
            if ($automaticTranslationIsEnabled === false) {
                continue;
            }

            $isInlineEditable = $propertyDefinition['ui']['inlineEditable'] ?? false;
            $translationConnector = $this->translationConnectors[$type] ?? null;

            if ($type === "string" && $this->translateInlineEditables && $isInlineEditable) {
                $translateProperties[] = new TranslatablePropertyName(
                    PropertyName::fromString($propertyName),
                    null,
                    $this->determineStringTranslationMode($propertyDefinition)
                );
            } elseif ($type === "string" && $automaticTranslationIsEnabled === true) {
                $translateProperties[] = new TranslatablePropertyName(
                    PropertyName::fromString($propertyName),
                    null,
                    $this->determineStringTranslationMode($propertyDefinition)
                );
            } elseif ($translationConnector && ($this->translateTypesWithConnectors || $automaticTranslationIsEnabled)) {
                $translationConnectorInstance = $this->objectManager->get($translationConnector);
                assert($translationConnectorInstance instanceof TranslationConnectorInterface);
                $translateProperties[] = new TranslatablePropertyName(
                    PropertyName::fromString($propertyName),
                    $translationConnectorInstance,
                    null
                );
            }
        }

        $this->firstLevelCache[$nodeType->name->value] = new NodeTypeTranslationDirective(
            (is_bool($explicitConfiguration)) ? $explicitConfiguration : count($translateProperties) > 0,
            TranslatablePropertyNames::fromArray($translateProperties),
        );

        return $this->firstLevelCache[$nodeType->name->value];
    }

    /**
     * @param mixed[] $propertyDefinition
     */
    private function determineStringTranslationMode(array $propertyDefinition): ?StringTranslationMode
    {
        $isInlineEditable = $propertyDefinition['ui']['inlineEditable'] ?? false;
        $configuredMode = $propertyDefinition['options']['stringTranslationMode']
            ?? (
            $isInlineEditable
                ? $this->defaultInlineEditableTranslationMode
                : $this->defaultNonInlineEditableTranslationMode
            );
        return StringTranslationMode::tryFrom($configuredMode);
    }
}
