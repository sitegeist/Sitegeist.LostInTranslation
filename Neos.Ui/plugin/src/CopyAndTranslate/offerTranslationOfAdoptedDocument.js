import { put, race, select, take, takeEvery } from 'redux-saga/effects'

import { actions, actionTypes, selectors } from '@neos-project/neos-ui-redux-store'

const pathOf = (contextPath) => (contextPath || '').split('@')[0]

/**
 * "Create and copy" in the dimension switcher adopts the open document into the new language without translating it.
 * Once the UI focuses the new variant, the server is asked whether it can be translated; it answers with the same
 * offer feedback as for pasted nodes, so the editor gets the same dialog.
 */
export function* offerTranslationOfAdoptedDocument() {
    yield takeEvery(actionTypes.UI.NodeVariantCreationDialog.CREATE_AND_COPY, function* () {
        const sourceDocument = yield select(selectors.CR.Nodes.documentNodeSelector)
        const sourceContextPath = sourceDocument?.contextPath
        if (!sourceContextPath) {
            return
        }

        while (true) {
            const { focus } = yield race({
                focus: take(actionTypes.UI.PageTree.FOCUS),
                otherDimensionSelected: take(actionTypes.CR.ContentDimensions.SELECT_PRESET),
            })
            if (!focus) {
                return
            }
            const adoptedContextPath = focus.payload.contextPath
            if (pathOf(adoptedContextPath) !== pathOf(sourceContextPath)) {
                continue
            }

            // A render still running when the translation flushes the content cache would store the untranslated
            // markup again afterwards, so the offer waits until the new variant has been rendered.
            const { loaded } = yield race({
                loaded: take(actionTypes.UI.ContentCanvas.STOP_LOADING),
                otherDimensionSelected: take(actionTypes.CR.ContentDimensions.SELECT_PRESET),
            })
            if (!loaded) {
                return
            }

            yield put(
                actions.Changes.persistChanges([
                    {
                        type: 'Sitegeist.LostInTranslation:OfferTranslationOfAdoptedNode',
                        subject: adoptedContextPath,
                        payload: { sourceContextPath },
                    },
                ])
            )
            return
        }
    })
}
