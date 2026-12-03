<?php

declare(strict_types=1);

namespace Sitegeist\LostInTranslation\Aop;

use Neos\Flow\Annotations as Flow;
use Neos\Flow\Aop\JoinPointInterface;
use Sitegeist\LostInTranslation\ContentRepository\NodeTranslationService;

/**
 * "Create and copy" in the Neos UI dimension switcher adopts a document with its content into the new language.
 * That content is not translated within the adoption request, which shows the editor nothing while it runs: the UI
 * sends a TranslateAdoptedNode change afterwards and shows the progress and the result.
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
