<?php

declare(strict_types=1);

namespace Sitegeist\LostInTranslation\Ui\Feedback;

use Neos\ContentRepository\Domain\Model\NodeInterface;
use Neos\Flow\Mvc\Controller\ControllerContext;
use Neos\Neos\Ui\Domain\Model\AbstractFeedback;
use Neos\Neos\Ui\Domain\Model\FeedbackInterface;

/**
 * Asks the editor whether a node that was just copied into another language should be translated.
 *
 * The UI answers a yes with the change named by $translationChangeType, as pasting and adopting a document variant
 * need different translations.
 */
class OfferTranslationOfCopiedNode extends AbstractFeedback
{
    public const TRANSLATE_COPIED_NODE = 'Sitegeist.LostInTranslation:TranslateCopiedNode';
    public const TRANSLATE_ADOPTED_NODE = 'Sitegeist.LostInTranslation:TranslateAdoptedNode';

    public function __construct(
        private readonly NodeInterface $sourceNode,
        private readonly NodeInterface $copiedNode,
        private readonly string $sourceLanguageLabel,
        private readonly string $targetLanguageLabel,
        private readonly string $translationChangeType,
    ) {
    }

    public function getType(): string
    {
        return 'Sitegeist.LostInTranslation:OfferTranslationOfCopiedNode';
    }

    public function getDescription(): string
    {
        return sprintf('Node "%s" was copied into another language and can be translated.', $this->copiedNode->getLabel());
    }

    public function isSimilarTo(FeedbackInterface $feedback): bool
    {
        return $feedback instanceof self
            && $feedback->copiedNode->getContextPath() === $this->copiedNode->getContextPath();
    }

    /**
     * @return array<string,string>
     */
    public function serializePayload(ControllerContext $controllerContext): array
    {
        return [
            'sourceContextPath' => $this->sourceNode->getContextPath(),
            'copiedContextPath' => $this->copiedNode->getContextPath(),
            'sourceLanguageLabel' => $this->sourceLanguageLabel,
            'targetLanguageLabel' => $this->targetLanguageLabel,
            'translationChangeType' => $this->translationChangeType,
        ];
    }
}
