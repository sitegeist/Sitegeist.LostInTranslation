<?php

declare(strict_types=1);

namespace Sitegeist\LostInTranslation\Ui\Changes;

use Neos\ContentRepository\Domain\Model\NodeInterface;
use Neos\Flow\Annotations as Flow;
use Neos\Neos\Ui\ContentRepository\Service\NodeService;
use Neos\Neos\Ui\Domain\Model\AbstractChange;

/**
 * A change on a node (the subject) that was copied into another language from the node at $sourceContextPath.
 */
abstract class AbstractCopiedNodeChange extends AbstractChange
{
    #[Flow\Inject]
    protected NodeService $nodeService;

    protected string $sourceContextPath = '';

    public function setSourceContextPath(string $sourceContextPath): void
    {
        $this->sourceContextPath = $sourceContextPath;
    }

    public function canApply()
    {
        return $this->getSourceNode() instanceof NodeInterface;
    }

    protected function getSourceNode(): ?NodeInterface
    {
        if ($this->sourceContextPath === '') {
            return null;
        }
        $sourceNode = $this->nodeService->getNodeFromContextPath($this->sourceContextPath);
        return $sourceNode instanceof NodeInterface ? $sourceNode : null;
    }
}
