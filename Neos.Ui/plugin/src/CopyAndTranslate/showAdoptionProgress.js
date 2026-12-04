import { race, select, take, takeEvery } from 'redux-saga/effects'

import { actionTypes, selectors } from '@neos-project/neos-ui-redux-store'

import { showTranslationProgress } from './translationRequest'

/**
 * "Create and copy" in the dimension switcher translates the new variant on the server, inside the request that
 * creates it. The UI shows nothing while that request runs, so the dialog shows a spinner until the dimension
 * switcher saga has finished, which it signals by updating the workspace info. Only the `once` strategy translates
 * on adoption, so the dialog is shown only for those languages.
 */
export const makeShowAdoptionProgress = (configuration) =>
    function* showAdoptionProgress() {
        const languageDimensionName = configuration?.languageDimensionName
        if (!configuration?.enabled || !languageDimensionName) {
            return
        }

        yield takeEvery(actionTypes.UI.NodeVariantCreationDialog.CREATE_AND_COPY, function* () {
            const activePresets = yield select(selectors.CR.ContentDimensions.activePresets)
            const targetPreset = activePresets?.[languageDimensionName]
            const translationStrategy = targetPreset?.options?.translationStrategy ?? 'once'
            if (!targetPreset || translationStrategy !== 'once') {
                return
            }

            let finish
            showTranslationProgress({
                targetLabel: targetPreset.label,
                finished: new Promise((resolve) => {
                    finish = resolve
                }),
            })
            yield race({
                updated: take(actionTypes.CR.Workspaces.UPDATE),
                otherDimensionSelected: take(actionTypes.CR.ContentDimensions.SELECT_PRESET),
            })
            finish()
        })
    }
