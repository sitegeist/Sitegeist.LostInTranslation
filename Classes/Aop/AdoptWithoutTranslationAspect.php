<?php

declare(strict_types=1);

namespace Sitegeist\LostInTranslation\Aop;

use Neos\Flow\Annotations as Flow;
use Neos\Flow\Aop\JoinPointInterface;
use Sitegeist\LostInTranslation\ContentRepository\NodeTranslationService;

/**
 * "Create and copy" in the Neos UI dimension switcher adopts a document with its content into the new language.
 * That content is not translated on adoption: the UI asks the editor afterwards and sends a TranslateAdoptedNode change
 * on a yes.
 */
#[Flow\Aspect]
class AdoptWithoutTranslationAspect
{
    #[Flow\Inject]
    protected NodeTranslationService $nodeTranslationService;

    #[Flow\Around('method(Neos\Neos\Controller\Service\NodesController->createAction())')]
    public function adoptWithoutTranslation(JoinPointInterface $joinPoint): mixed
    {
        if ($joinPoint->getMethodArgument('mode') !== 'adoptFromAnotherDimensionAndCopyContent') {
            return $joinPoint->getAdviceChain()->proceed($joinPoint);
        }

        return $this->nodeTranslationService->withoutTranslationOnAdoption(
            fn () => $joinPoint->getAdviceChain()->proceed($joinPoint)
        );
    }
}
