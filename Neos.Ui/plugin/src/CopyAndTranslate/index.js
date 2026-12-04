import { OFFER_TRANSLATION_FEEDBACK, offerTranslationFeedbackHandler } from './offerTranslationFeedbackHandler'
import { makeShowAdoptionProgress } from './showAdoptionProgress'
import TranslatePasteDialog from './TranslatePasteDialog'

export function registerCopyAndTranslate(globalRegistry, frontendConfiguration) {
    globalRegistry.get('serverFeedbackHandlers').set(`${OFFER_TRANSLATION_FEEDBACK}/Main`, offerTranslationFeedbackHandler)
    globalRegistry.get('containers').set('Modals/Sitegeist.LostInTranslation:TranslatePasteDialog', TranslatePasteDialog)
    globalRegistry.get('sagas').set('Sitegeist.LostInTranslation/showAdoptionProgress', {
        saga: makeShowAdoptionProgress(frontendConfiguration['Sitegeist.LostInTranslation']),
    })
}
