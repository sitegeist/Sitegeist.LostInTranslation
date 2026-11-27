<?php

declare(strict_types=1);

namespace Sitegeist\LostInTranslation\Ui\Changes;

use Neos\ContentRepository\Domain\Model\NodeInterface;
use Neos\Flow\Annotations as Flow;
use Sitegeist\LostInTranslation\ContentRepository\NodeTranslationService;
use Sitegeist\LostInTranslation\Ui\Feedback\OfferTranslationOfCopiedNode;

/**
 * Sent by the UI after "Create and copy" in the dimension switcher adopted a document (the subject) into another
 * language. That request does not go through the change API, so it cannot carry feedback itself; this change answers
 * with the translation offer if the document can be translated.
 */
class OfferTranslationOfAdoptedNode extends AbstractCopiedNodeChange
{
    #[Flow\Inject]
    protected NodeTranslationService $nodeTranslationService;

    public function apply()
    {
        $sourceNode = $this->getSourceNode();
        $adoptedNode = $this->getSubject();
        if (!$sourceNode instanceof NodeInterface
            || !$this->nodeTranslationService->canTranslateCopiedNode($sourceNode, $adoptedNode)) {
            return;
        }

        $this->feedbackCollection->add(new OfferTranslationOfCopiedNode(
            $sourceNode,
            $adoptedNode,
            $this->nodeTranslationService->getLanguageLabel($sourceNode),
            $this->nodeTranslationService->getLanguageLabel($adoptedNode),
            OfferTranslationOfCopiedNode::TRANSLATE_ADOPTED_NODE
        ));
    }
}
