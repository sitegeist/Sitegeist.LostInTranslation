<?php

declare(strict_types=1);

namespace Sitegeist\LostInTranslation\Ui\Changes;

use Neos\ContentRepository\Domain\Model\NodeInterface;
use Neos\Flow\Annotations as Flow;
use Neos\Neos\Ui\Domain\Model\Feedback\Messages\Error;
use Neos\Neos\Ui\Domain\Model\Feedback\Messages\Success;
use Neos\Neos\Ui\Domain\Model\Feedback\Operations\UpdateNodeInfo;
use Sitegeist\LostInTranslation\ContentRepository\NodeTranslationService;

/**
 * Translates a pasted node (the subject) from the node it was copied from, after the editor accepted the offer made by
 * the OfferTranslationOfCopiedNode feedback.
 */
class TranslateCopiedNode extends AbstractCopiedNodeChange
{
    #[Flow\Inject]
    protected NodeTranslationService $nodeTranslationService;

    public function apply(): void
    {
        $sourceNode = $this->getSourceNode();
        if (!$sourceNode instanceof NodeInterface) {
            return;
        }

        $copiedNode = $this->getSubject();
        $failedNodes = $this->translate($sourceNode, $copiedNode);
        if ($failedNodes === []) {
            $success = new Success();
            $success->setMessage('The copied content was translated');
            $this->feedbackCollection->add($success);
        } else {
            $error = new Error();
            $error->setMessage(count($failedNodes) . ' of the copied nodes could not be translated and still contain the original text');
            $this->feedbackCollection->add($error);
        }

        $updateNodeInfo = new UpdateNodeInfo();
        $updateNodeInfo->setNode($copiedNode);
        $updateNodeInfo->recursive();
        $this->feedbackCollection->add($updateNodeInfo);
        $this->updateWorkspaceInfo();
        $this->reloadDocument();
    }

    /**
     * @return NodeInterface[] the nodes whose translation failed
     */
    protected function translate(NodeInterface $sourceNode, NodeInterface $copiedNode): array
    {
        return $this->nodeTranslationService->translateCopiedNode($sourceNode, $copiedNode);
    }
}
