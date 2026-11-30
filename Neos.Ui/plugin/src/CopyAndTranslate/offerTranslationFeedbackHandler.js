import { actions } from '@neos-project/neos-ui-redux-store'

import { askForTranslation } from './translationRequest'

export const OFFER_TRANSLATION_FEEDBACK = 'Sitegeist.LostInTranslation:OfferTranslationOfCopiedNode'
const TRANSLATE_ADOPTED_NODE = 'Sitegeist.LostInTranslation:TranslateAdoptedNode'

const isSaving = (store) => Boolean(store.getState().ui?.remote?.isSaving)

/**
 * Resolves when the change request that carries the just dispatched changes has finished.
 *
 * The Neos UI sends one change request at a time: changes dispatched while another request is running wait for it and
 * go out right after it. So the request with the dispatched changes ends with the first end of saving if nothing was
 * being saved on dispatch, and with the second one otherwise.
 */
function persistChangesAndWait(store, changes) {
    let remainingSaveEnds = isSaving(store) ? 2 : 1
    return new Promise((resolve) => {
        let wasSaving = isSaving(store)
        const unsubscribe = store.subscribe(() => {
            const saving = isSaving(store)
            if (wasSaving && !saving) {
                remainingSaveEnds--
                if (remainingSaveEnds === 0) {
                    unsubscribe()
                    resolve()
                }
            }
            wasSaving = saving
        })
        store.dispatch(actions.Changes.persistChanges(changes))
    })
}

/**
 * Pasting several nodes at once yields one offer per node in the same response. The handler runs once per offer, so
 * only the first one asks, and the answer applies to all of them.
 */
export function offerTranslationFeedbackHandler(payload, { store, allFeedbacksFromThisRequest }) {
    const offers = allFeedbacksFromThisRequest
        .filter((feedback) => feedback.type === OFFER_TRANSLATION_FEEDBACK)
        .map((feedback) => feedback.payload)
    if (offers[0] !== payload) {
        return
    }

    askForTranslation({
        sourceLabel: payload.sourceLanguageLabel,
        targetLabel: payload.targetLanguageLabel,
        isAdoption: payload.translationChangeType === TRANSLATE_ADOPTED_NODE,
        translate: () =>
            persistChangesAndWait(
                store,
                offers.map((offer) => ({
                    type: offer.translationChangeType,
                    subject: offer.copiedContextPath,
                    payload: { sourceContextPath: offer.sourceContextPath },
                }))
            ),
    })
}
