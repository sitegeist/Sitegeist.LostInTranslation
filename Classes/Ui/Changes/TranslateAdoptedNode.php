<?php

declare(strict_types=1);

namespace Sitegeist\LostInTranslation\Ui\Changes;

use Neos\ContentRepository\Domain\Model\NodeInterface;

/**
 * Translates a document variant (the subject) created with "Create and copy" in the dimension switcher, together with
 * its content, after the editor accepted the offer.
 */
class TranslateAdoptedNode extends TranslateCopiedNode
{
    protected function translate(NodeInterface $sourceNode, NodeInterface $copiedNode): array
    {
        return $this->nodeTranslationService->translateAdoptedNode($sourceNode, $copiedNode);
    }
}
