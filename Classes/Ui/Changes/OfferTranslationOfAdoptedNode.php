<?php

declare(strict_types=1);

namespace Sitegeist\LostInTranslation\Ui\Changes;

use Neos\ContentRepository\Domain\Model\Node;
use Neos\ContentRepository\Domain\Model\NodeInterface;
use Neos\Flow\Annotations as Flow;
use Sitegeist\LostInTranslation\ContentRepository\NodeTranslationService;
use Sitegeist\LostInTranslation\Ui\Feedback\OfferTranslationOfCopiedNode;

/**
 * Sent by the UI after "Create and copy" in the dimension switcher adopted a document (the subject) into another
 * language. That request does not go through the change API, so it cannot carry feedback itself; this change answers
 * with the translation offer if the document can be translated, which the UI accepts right away.
 *
 * The adoption also creates the parent documents missing in the target language, with their content. The UI knows
 * how many from the variant creation dialog and passes that number, so the offer covers those parents as well and
 * the translation covers everything the adoption created.
 */
class OfferTranslationOfAdoptedNode extends AbstractCopiedNodeChange
{
    #[Flow\Inject]
    protected NodeTranslationService $nodeTranslationService;

    protected int $parentsToTranslate = 0;

    public function setParentsToTranslate(int $parentsToTranslate): void
    {
        $this->parentsToTranslate = $parentsToTranslate;
    }

    public function apply()
    {
        $sourceNode = $this->getSourceNode();
        $adoptedNode = $this->getSubject();
        if (!$sourceNode instanceof NodeInterface
            || !$this->nodeTranslationService->canTranslateAdoptedNode($sourceNode, $adoptedNode)) {
            return;
        }

        $this->offerTranslation($sourceNode, $adoptedNode);

        $sourceParent = $sourceNode;
        $adoptedParent = $adoptedNode;
        for ($i = 0; $i < $this->parentsToTranslate; $i++) {
            $sourceParent = $sourceParent->getParent();
            $adoptedParent = $adoptedParent->getParent();
            if (!$sourceParent instanceof NodeInterface
                || !$adoptedParent instanceof NodeInterface
                || $sourceParent->getIdentifier() !== $adoptedParent->getIdentifier()
                || !$this->isUnpublishedVariant($adoptedParent)) {
                break;
            }
            $this->offerTranslation($sourceParent, $adoptedParent);
        }
    }

    /**
     * The number of parents comes from the client. Only a variant that exists in the editor's workspace alone can
     * have been created by this adoption, so published translations are never offered for overwriting. A parent
     * shown through a dimension fallback is the source node itself, not a variant.
     */
    private function isUnpublishedVariant(NodeInterface $node): bool
    {
        return $node instanceof Node
            && $node->dimensionsAreMatchingTargetDimensionValues()
            && $node->getWorkspace()->getName() === $node->getContext()->getWorkspaceName();
    }

    private function offerTranslation(NodeInterface $sourceNode, NodeInterface $adoptedNode): void
    {
        $this->feedbackCollection->add(new OfferTranslationOfCopiedNode(
            $sourceNode,
            $adoptedNode,
            $this->nodeTranslationService->getLanguageLabel($sourceNode),
            $this->nodeTranslationService->getLanguageLabel($adoptedNode),
            OfferTranslationOfCopiedNode::TRANSLATE_ADOPTED_NODE
        ));
    }
}
